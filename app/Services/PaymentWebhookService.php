<?php

namespace App\Services;

use App\Models\PaymentGatewayTransaction;
use App\Models\PaymentWebhookEvent;
use App\Models\SubscriptionPayment;
use App\Services\Gateways\GatewayStatus;
use App\Services\Gateways\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Webhook gateway adalah sumber konfirmasi. Setiap notifikasi dicatat sekali,
 * diverifikasi, divalidasi terhadap invoice lokal, lalu diterapkan dengan
 * idempotency agar replay/urutan terbalik tidak mengubah transaksi.
 */
final class PaymentWebhookService
{
    public function __construct(private readonly SubscriptionBillingService $billing) {}

    /**
     * @return array{status: string, http: int}
     */
    public function handle(PaymentGateway $gateway, Request $request): array
    {
        $payload = $request->json()->all();
        $payload = is_array($payload) ? $payload : [];
        $eventKey = $gateway->webhookEventKey($payload);
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = $values[0] ?? null;
        }

        $verified = $gateway->verifyWebhook($payload, $headers);

        return DB::transaction(function () use ($gateway, $payload, $eventKey, $verified): array {
            $event = PaymentWebhookEvent::firstOrCreate([
                'gateway' => $gateway->name(),
                'event_key' => $eventKey,
            ], [
                'event_type' => (string) ($payload['event'] ?? $payload['transaction_status'] ?? ''),
                'status' => PaymentWebhookEvent::STATUS_PROCESSING,
                'received_at' => now(),
            ]);

            $event = PaymentWebhookEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($event->status === PaymentWebhookEvent::STATUS_PROCESSED) {
                return ['status' => 'duplicate', 'http' => 200];
            }

            if (! $verified) {
                $event->update([
                    'status' => PaymentWebhookEvent::STATUS_REJECTED,
                    'response_code' => 403,
                    'error_message' => 'Tanda tangan webhook tidak valid.',
                    'processed_at' => now(),
                ]);

                Log::warning('Webhook gateway ditolak.', [
                    'gateway' => $gateway->name(),
                    'event_key' => $eventKey,
                ]);

                return ['status' => 'invalid_signature', 'http' => 403];
            }

            try {
                $status = $gateway->parseWebhook($payload);

                if ($status === null || $status->status === GatewayStatus::PENDING) {
                    $event->update([
                        'status' => PaymentWebhookEvent::STATUS_IGNORED,
                        'response_code' => 200,
                        'processed_at' => now(),
                    ]);

                    return ['status' => 'ignored', 'http' => 200];
                }

                $payment = $this->findPayment($gateway, $status);

                if ($payment === null) {
                    $event->update([
                        'status' => PaymentWebhookEvent::STATUS_FAILED,
                        'gateway_status' => $status->rawStatus,
                        'resource_id' => $this->resourceId($status),
                        'response_code' => 422,
                        'error_message' => 'Referensi pembayaran tidak ditemukan.',
                        'processed_at' => now(),
                    ]);

                    return ['status' => 'payment_not_found', 'http' => 422];
                }

                if (! $this->matchesPayment($status, $payment)) {
                    $event->update([
                        'status' => PaymentWebhookEvent::STATUS_FAILED,
                        'gateway_status' => $status->rawStatus,
                        'resource_id' => $this->resourceId($status),
                        'tenant_id' => $payment->tenant_id,
                        'subscription_payment_id' => $payment->id,
                        'response_code' => 422,
                        'error_message' => 'Nominal atau mata uang webhook tidak cocok dengan invoice.',
                        'processed_at' => now(),
                    ]);

                    Log::warning('Webhook gateway gagal validasi nominal.', [
                        'gateway' => $gateway->name(),
                        'payment_id' => $payment->id,
                        'event_key' => $eventKey,
                    ]);

                    return ['status' => 'amount_mismatch', 'http' => 422];
                }

                $this->billing->applyGatewayStatus($payment, $status);

                PaymentGatewayTransaction::query()->updateOrCreate([
                    'gateway' => $gateway->name(),
                    'reference_id' => $status->referenceId ?? $this->resourceId($status) ?? '',
                    'type' => 'webhook',
                ], [
                    'tenant_id' => $payment->tenant_id,
                    'subscription_payment_id' => $payment->id,
                    'gateway_transaction_id' => $status->transactionId,
                    'gateway_checkout_id' => $status->checkoutId,
                    'status' => $status->status,
                    'amount' => $status->amount ?? $payment->amount,
                    'currency' => $status->currency ?? config('billing.currency'),
                    'channel' => $status->channel,
                    'occurred_at' => now(),
                ]);

                $event->update([
                    'status' => PaymentWebhookEvent::STATUS_PROCESSED,
                    'gateway_status' => $status->rawStatus ?? $status->status,
                    'resource_id' => $this->resourceId($status),
                    'tenant_id' => $payment->tenant_id,
                    'subscription_payment_id' => $payment->id,
                    'amount' => $status->amount,
                    'currency' => $status->currency,
                    'response_code' => 200,
                    'processed_at' => now(),
                ]);

                return ['status' => 'ok', 'http' => 200];
            } catch (Throwable $exception) {
                report($exception);

                $event->update([
                    'status' => PaymentWebhookEvent::STATUS_FAILED,
                    'response_code' => 500,
                    'error_message' => mb_strcut($exception->getMessage(), 0, 500),
                    'processed_at' => now(),
                ]);

                return ['status' => 'processing_failed', 'http' => 500];
            }
        });
    }

    private function findPayment(PaymentGateway $gateway, GatewayStatus $status): ?SubscriptionPayment
    {
        return SubscriptionPayment::withoutGlobalScope('tenant')
            ->where('gateway', $gateway->name())
            ->where(function ($query) use ($status): void {
                if ($status->referenceId !== null) {
                    $query->orWhere('gateway_order_id', $status->referenceId);
                }

                if ($status->transactionId !== null) {
                    $query->orWhere('gateway_reference', $status->transactionId);
                }

                if ($status->checkoutId !== null) {
                    $query->orWhere('gateway_checkout_id', $status->checkoutId);
                }
            })
            ->latest('id')
            ->first();
    }

    private function matchesPayment(GatewayStatus $status, SubscriptionPayment $payment): bool
    {
        if ($status->amount !== null && $status->amount !== (int) $payment->amount) {
            return false;
        }

        if ($status->currency !== null && strtoupper($status->currency) !== (string) config('billing.currency')) {
            return false;
        }

        return true;
    }

    private function resourceId(GatewayStatus $status): ?string
    {
        return $status->transactionId ?? $status->checkoutId ?? $status->referenceId;
    }
}

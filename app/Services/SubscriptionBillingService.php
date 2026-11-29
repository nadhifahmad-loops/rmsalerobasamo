<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Aturan tagihan langganan: invoice per periode, pembayaran via gateway, dan
 * konfirmasi dari webhook/rekonsiliasi. Uang tidak pernah dianggap diterima
 * hanya karena browser mengirim status lunas.
 */
final class SubscriptionBillingService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Bangkitkan invoice untuk trial yang habis dan periode aktif yang lewat.
     * Dijalankan oleh scheduler; aman bila dijalankan dua kali karena ada
     * unique constraint (subscription_id, period_start).
     *
     * @return array{created: int, failed: int}
     */
    public function generateDueInvoices(): array
    {
        $due = Subscription::withoutGlobalScope('tenant')
            ->with(['tenant', 'plan'])
            ->where('status', '!=', Subscription::STATUS_CANCELLED)
            ->where('grandfathered', false)
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('status', Subscription::STATUS_TRIAL)
                        ->whereNotNull('trial_ends_at')
                        ->where('trial_ends_at', '<=', now());
                })->orWhere(function ($query): void {
                    $query->where('status', Subscription::STATUS_ACTIVE)
                        ->whereNotNull('current_period_end')
                        ->where('current_period_end', '<=', now());
                });
            })
            ->orderBy('id')
            ->get();

        $created = 0;
        $failed = 0;
        $previous = $this->context->tenant();

        foreach ($due as $subscription) {
            try {
                $generated = DB::transaction(function () use ($subscription, $previous): bool {
                    $tenant = $subscription->tenant;
                    $plan = $subscription->plan;

                    if ($tenant === null || $plan === null) {
                        throw new RuntimeException('Tenant atau paket subscription tidak ditemukan.');
                    }

                    $this->context->set($tenant);

                    try {
                        $locked = Subscription::query()
                            ->whereKey($subscription->id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if ($locked->grandfathered || $locked->status === Subscription::STATUS_CANCELLED) {
                            return false;
                        }

                        $start = $locked->status === Subscription::STATUS_TRIAL
                            ? $locked->trial_ends_at?->copy()
                            : $locked->current_period_end?->copy();

                        if ($start === null || $start->greaterThan(now())) {
                            return false;
                        }

                        $end = $start->copy()->addMonths(max(1, $plan->interval_months));

                        if (SubscriptionInvoice::query()
                            ->where('subscription_id', $locked->id)
                            ->where('period_start', $start)
                            ->exists()) {
                            return false;
                        }

                        $invoice = SubscriptionInvoice::query()->create([
                            'subscription_id' => $locked->id,
                            'plan_id' => $plan->id,
                            'invoice_number' => $this->invoiceNumber($tenant->id),
                            'plan_name' => $plan->name,
                            'amount' => $plan->price,
                            'period_start' => $start,
                            'period_end' => $end,
                            'due_at' => $start,
                            'status' => SubscriptionInvoice::STATUS_UNPAID,
                        ]);

                        $locked->update([
                            'status' => Subscription::STATUS_PAST_DUE,
                            'current_period_start' => $start,
                            'current_period_end' => $end,
                        ]);

                        AuditLog::record('subscription.invoice_generated', 'subscription_invoice', $invoice->id, [
                            'tenant_id' => $tenant->id,
                            'invoice_number' => $invoice->invoice_number,
                            'amount' => $invoice->amount,
                        ]);

                        return true;
                    } finally {
                        $this->context->set($previous);
                    }
                });

                $created += $generated ? 1 : 0;
            } catch (Throwable $exception) {
                $failed++;
                Log::error('Gagal membuat invoice langganan.', [
                    'subscription_id' => $subscription->id,
                    'tenant_id' => $subscription->tenant_id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        $this->context->set($previous);

        return ['created' => $created, 'failed' => $failed];
    }

    /**
     * Buat sesi pembayaran gateway. Nominal tidak pernah diterima dari browser.
     *
     * @return array{order_id: string, redirect_url: string}
     */
    public function initiateGatewayPayment(
        SubscriptionInvoice $invoice,
        MidtransGateway $gateway,
    ): array {
        $tenantId = $this->context->requireId();

        return DB::transaction(function () use ($invoice, $gateway, $tenantId): array {
            $locked = SubscriptionInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [
                SubscriptionInvoice::STATUS_UNPAID,
                SubscriptionInvoice::STATUS_REJECTED,
            ], true)) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan ini tidak menerima pembayaran baru.',
                ]);
            }

            $hasPending = SubscriptionPayment::query()
                ->where('invoice_id', $locked->id)
                ->where('status', SubscriptionPayment::STATUS_PENDING)
                ->exists();

            if ($hasPending) {
                throw ValidationException::withMessages([
                    'invoice' => 'Masih ada pembayaran yang menunggu konfirmasi.',
                ]);
            }

            $orderId = $locked->invoice_number.'-'.strtoupper(Str::random(6));
            $charge = $gateway->createCharge(
                $orderId,
                $locked->amount,
                $locked->plan_name,
                Tenant::findOrFail($tenantId)->name,
            );

            $payment = SubscriptionPayment::query()->create([
                'invoice_id' => $locked->id,
                'payment_number' => $this->paymentNumber($tenantId),
                'amount' => $locked->amount,
                'payment_method' => SubscriptionPayment::METHOD_MIDTRANS,
                'gateway' => $gateway->name(),
                'gateway_order_id' => $orderId,
                'gateway_status' => 'pending',
                'gateway_redirect_url' => $charge['redirect_url'],
                'status' => SubscriptionPayment::STATUS_PENDING,
                'submitted_at' => now(),
            ]);

            $locked->update([
                'status' => SubscriptionInvoice::STATUS_PENDING_VERIFICATION,
                'rejection_note' => null,
            ]);

            AuditLog::record('subscription.payment_initiated', 'subscription_payment', $payment->id, [
                'invoice_number' => $locked->invoice_number,
                'amount' => $payment->amount,
                'gateway' => $gateway->name(),
            ]);

            return [
                'order_id' => $orderId,
                'redirect_url' => $charge['redirect_url'],
            ];
        });
    }

    /**
     * Terapkan status yang sudah diverifikasi gateway, baik dari webhook maupun
     * dari job rekonsiliasi. Status terminal tidak boleh berubah lagi.
     */
    public function applyGatewayStatus(
        SubscriptionPayment $payment,
        string $gatewayStatus,
        bool $success,
        bool $failure,
        ?string $reference,
        ?string $message,
    ): SubscriptionPayment {
        if (in_array($payment->status, [SubscriptionPayment::STATUS_PAID, SubscriptionPayment::STATUS_REJECTED], true)) {
            return $payment;
        }

        $fresh = SubscriptionPayment::withoutGlobalScope('tenant')
            ->whereKey($payment->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (in_array($fresh->status, [SubscriptionPayment::STATUS_PAID, SubscriptionPayment::STATUS_REJECTED], true)) {
            return $fresh;
        }

        $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fresh->invoice_id);
        $gatewayData = [
            'gateway_status' => $gatewayStatus,
            'gateway_reference' => $reference,
            'system_actor' => true,
        ];

        if ($success) {
            $gatewayData['paid_at'] = now();

            return $this->approvePayment($invoice, (int) $fresh->id, $gatewayData);
        }

        if ($failure) {
            return $this->rejectPayment($invoice, $message ?? 'Pembayaran gagal.', (int) $fresh->id, $gatewayData);
        }

        $fresh->update(['gateway_status' => $gatewayStatus]);

        return $fresh;
    }

    /**
     * Konfirmasi pembayaran. Dipakai oleh gateway maupun oleh prosedur
     * pemulihan Super Admin. Invoice dikunci untuk mencegah konfirmasi ganda.
     *
     * @param  array<string, mixed>  $gatewayData
     */
    public function approvePayment(
        SubscriptionInvoice $invoice,
        ?int $paymentId = null,
        array $gatewayData = [],
    ): SubscriptionPayment {
        return DB::transaction(function () use ($invoice, $paymentId, $gatewayData): SubscriptionPayment {
            $systemActor = (bool) ($gatewayData['system_actor'] ?? false);
            $locked = SubscriptionInvoice::withoutGlobalScope('tenant')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SubscriptionInvoice::STATUS_PENDING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan tidak dalam status menunggu verifikasi.',
                ]);
            }

            $paymentQuery = SubscriptionPayment::withoutGlobalScope('tenant')
                ->where('invoice_id', $locked->id)
                ->where('status', SubscriptionPayment::STATUS_PENDING);

            if ($paymentId !== null) {
                $paymentQuery->whereKey($paymentId);
            }

            $payment = $paymentQuery->latest('id')->firstOrFail();

            $payment->update([
                'status' => SubscriptionPayment::STATUS_PAID,
                'verified_at' => now(),
                'verified_by' => $systemActor ? null : auth()->id(),
                'paid_at' => $gatewayData['paid_at'] ?? now(),
                'gateway_status' => $gatewayData['gateway_status'] ?? $payment->gateway_status,
                'gateway_reference' => $gatewayData['gateway_reference'] ?? $payment->gateway_reference,
            ]);

            $subscription = Subscription::withoutGlobalScope('tenant')
                ->whereKey($locked->subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Periode yang dibayar tidak dimulai ulang: pembayaran membawa
            // langganan ke status active untuk periode pada invoice.
            $subscription->update([
                'status' => Subscription::STATUS_ACTIVE,
                'current_period_start' => $locked->period_start,
                'current_period_end' => $locked->period_end,
            ]);

            $locked->update(['status' => SubscriptionInvoice::STATUS_PAID]);

            $this->recordPaymentAudit('platform.subscription_payment_approved', $payment, [
                'tenant_id' => $locked->tenant_id,
                'invoice_number' => $locked->invoice_number,
                'amount' => $payment->amount,
                'gateway' => $payment->gateway,
            ], $systemActor);

            return $payment;
        });
    }

    /**
     * Tolak pembayaran yang Gagal dikonfirmasi gateway. Alasan tetap disimpan.
     *
     * @param  array<string, mixed>  $gatewayData
     */
    public function rejectPayment(
        SubscriptionInvoice $invoice,
        string $reason,
        ?int $paymentId = null,
        array $gatewayData = [],
    ): SubscriptionPayment {
        return DB::transaction(function () use ($invoice, $reason, $paymentId, $gatewayData): SubscriptionPayment {
            $systemActor = (bool) ($gatewayData['system_actor'] ?? false);
            $locked = SubscriptionInvoice::withoutGlobalScope('tenant')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SubscriptionInvoice::STATUS_PENDING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan tidak dalam status menunggu verifikasi.',
                ]);
            }

            $paymentQuery = SubscriptionPayment::withoutGlobalScope('tenant')
                ->where('invoice_id', $locked->id)
                ->where('status', SubscriptionPayment::STATUS_PENDING);

            if ($paymentId !== null) {
                $paymentQuery->whereKey($paymentId);
            }

            $payment = $paymentQuery->latest('id')->firstOrFail();

            $payment->update([
                'status' => SubscriptionPayment::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'verified_at' => now(),
                'verified_by' => $systemActor ? null : auth()->id(),
                'gateway_status' => $gatewayData['gateway_status'] ?? $payment->gateway_status,
                'gateway_reference' => $gatewayData['gateway_reference'] ?? $payment->gateway_reference,
            ]);

            $locked->update([
                'status' => SubscriptionInvoice::STATUS_REJECTED,
                'rejection_note' => $reason,
            ]);

            $this->recordPaymentAudit('platform.subscription_payment_rejected', $payment, [
                'tenant_id' => $locked->tenant_id,
                'invoice_number' => $locked->invoice_number,
                'gateway' => $payment->gateway,
            ], $systemActor);

            return $payment;
        });
    }

    /**
     * Webhook gateway berjalan tanpa pengguna login; Super Admin memakai
     * recordPlatform(). Keduanya menulis audit dengan tenant_id = null.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function recordPaymentAudit(
        string $action,
        SubscriptionPayment $payment,
        array $metadata,
        bool $systemActor = false,
    ): void {
        $canUsePlatformActor = auth()->check() && $this->context->id() === null;

        if ($canUsePlatformActor && ! $systemActor) {
            AuditLog::recordPlatform($action, 'subscription_payment', $payment->id, $metadata);

            return;
        }

        AuditLog::recordSystem($action, 'subscription_payment', $payment->id, $metadata);
    }

    private function invoiceNumber(int $tenantId): string
    {
        return 'INV-'.now()->format('Ymd').'-'.str_pad((string) $tenantId, 4, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(5));
    }

    private function paymentNumber(int $tenantId): string
    {
        return 'PAY-'.now()->format('Ymd').'-'.str_pad((string) $tenantId, 4, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(5));
    }
}

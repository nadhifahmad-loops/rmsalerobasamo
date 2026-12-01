<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaymentGatewayTransaction;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Gateways\GatewayCheckoutRequest;
use App\Services\Gateways\GatewayStatus;
use App\Services\Gateways\PaymentGateway;
use App\Support\BillingSettings;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Aturan tagihan langganan: invoice per periode, pembayaran via gateway, dan
 * konfirmasi dari webhook/rekonsiliasi. Uang tidak pernah dianggap diterima
 * hanya karena browser mengirim status lunas.
 */
final class SubscriptionBillingService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionNotificationService $notifications,
        private readonly BillingSettings $settings,
    ) {}

    /**
     * Bangkitkan invoice untuk trial yang habis dan periode aktif yang lewat.
     * Aman dijalankan dua kali karena ada unique constraint (subscription_id,
     * period_start).
     *
     * @return array{created: int, failed: int}
     */
    public function generateDueInvoices(): array
    {
        $due = Subscription::withoutGlobalScope('tenant')
            ->with(['tenant', 'plan'])
            ->whereNotIn('status', [
                Subscription::STATUS_CANCELED,
                Subscription::STATUS_EXPIRED,
                Subscription::STATUS_SUSPENDED,
            ])
            ->where('grandfathered', false)
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('status', Subscription::STATUS_TRIALING)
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

                        if ($locked->grandfathered || in_array($locked->status, [
                            Subscription::STATUS_CANCELED,
                            Subscription::STATUS_EXPIRED,
                            Subscription::STATUS_SUSPENDED,
                        ], true)) {
                            return false;
                        }

                        $start = $locked->status === Subscription::STATUS_TRIALING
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
                            'status' => SubscriptionInvoice::STATUS_PENDING,
                        ]);

                        $locked->update([
                            'status' => Subscription::STATUS_PAST_DUE,
                            'current_period_start' => $start,
                            'current_period_end' => $end,
                            'grace_until' => $locked->grace_until ?? now()->addDays($this->settings->graceDays()),
                        ]);

                        AuditLog::record('subscription.invoice_generated', 'subscription_invoice', $invoice->id, [
                            'tenant_id' => $tenant->id,
                            'invoice_number' => $invoice->invoice_number,
                            'amount' => $invoice->amount,
                        ]);

                        $this->notifications->invoiceCreated($invoice);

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
        PaymentGateway $gateway,
    ): array {
        $tenantId = $this->context->requireId();

        return DB::transaction(function () use ($invoice, $gateway, $tenantId): array {
            $locked = SubscriptionInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [
                SubscriptionInvoice::STATUS_PENDING,
                SubscriptionInvoice::STATUS_FAILED,
                SubscriptionInvoice::STATUS_EXPIRED,
            ], true)) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan ini tidak menerima pembayaran baru.',
                ]);
            }

            if (SubscriptionPayment::query()
                ->where('invoice_id', $locked->id)
                ->where('status', SubscriptionPayment::STATUS_PENDING)
                ->exists()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Masih ada pembayaran yang menunggu konfirmasi.',
                ]);
            }

            $referenceId = $locked->invoice_number.'-'.strtoupper(Str::random(6));
            $tenant = Tenant::findOrFail($tenantId);
            $ownerEmail = User::query()->find($tenant->owner_user_id)?->email;
            $returnUrls = config('billing.return_urls.'.$gateway->name(), []);

            $checkout = $gateway->createCheckout(new GatewayCheckoutRequest(
                referenceId: $referenceId,
                amount: (int) $locked->amount,
                currency: (string) config('billing.currency'),
                description: 'Langganan '.$locked->plan_name.' '.$locked->invoice_number,
                customerReference: 'tenant'.$tenantId,
                customerName: $tenant->name,
                customerEmail: $tenant->email ?: $ownerEmail,
                returnUrl: is_array($returnUrls) ? ($returnUrls['success'] ?? null) : null,
                cancelUrl: is_array($returnUrls) ? ($returnUrls['cancel'] ?? null) : null,
                metadata: [
                    'tenant_id' => $tenantId,
                    'subscription_invoice_id' => $locked->id,
                ],
            ));

            $payment = SubscriptionPayment::query()->create([
                'invoice_id' => $locked->id,
                'payment_number' => $this->paymentNumber($tenantId),
                'amount' => $locked->amount,
                'payment_method' => strtoupper($gateway->name()),
                'gateway' => $gateway->name(),
                'gateway_order_id' => $referenceId,
                'gateway_checkout_id' => $checkout->checkoutId,
                'gateway_status' => GatewayStatus::PENDING,
                'gateway_redirect_url' => $checkout->redirectUrl,
                'status' => SubscriptionPayment::STATUS_PENDING,
                'submitted_at' => now(),
            ]);

            PaymentGatewayTransaction::query()->create([
                'tenant_id' => $tenantId,
                'subscription_payment_id' => $payment->id,
                'gateway' => $gateway->name(),
                'reference_id' => $referenceId,
                'gateway_checkout_id' => $checkout->checkoutId,
                'type' => 'checkout',
                'status' => GatewayStatus::PENDING,
                'amount' => $locked->amount,
                'currency' => config('billing.currency'),
                'occurred_at' => $checkout->expiresAt,
            ]);

            $locked->update([
                'status' => SubscriptionInvoice::STATUS_AWAITING_PAYMENT,
                'rejection_note' => null,
            ]);

            AuditLog::record('subscription.payment_initiated', 'subscription_payment', $payment->id, [
                'invoice_number' => $locked->invoice_number,
                'amount' => $payment->amount,
                'gateway' => $gateway->name(),
            ]);

            return [
                'order_id' => $referenceId,
                'redirect_url' => $checkout->redirectUrl,
            ];
        });
    }

    /**
     * Terapkan status tervalidasi dari webhook maupun rekonsiliasi. Status
     * terminal tidak ditimpa kecuali refund setelah pembayaran lunas.
     */
    public function applyGatewayStatus(
        SubscriptionPayment $payment,
        GatewayStatus $status,
    ): SubscriptionPayment {
        return DB::transaction(function () use ($payment, $status): SubscriptionPayment {
            $fresh = SubscriptionPayment::withoutGlobalScope('tenant')
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')
                ->whereKey($fresh->invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($fresh->status === SubscriptionPayment::STATUS_REFUNDED) {
                return $fresh;
            }

            if ($fresh->status === SubscriptionPayment::STATUS_PAID) {
                return $status->status === GatewayStatus::REFUNDED
                    ? $this->refundLocked($invoice, $fresh, $status)
                    : $fresh;
            }

            if ($fresh->status !== SubscriptionPayment::STATUS_PENDING) {
                return $fresh;
            }

            $updates = $this->gatewayUpdates($status);

            if ($status->channel !== null) {
                $updates['payment_method'] = strtoupper($status->channel);
            }

            $fresh->update($updates);

            return match ($status->status) {
                GatewayStatus::SUCCEEDED => $this->settleLocked($invoice, $fresh, true),
                GatewayStatus::FAILED => $this->failLocked(
                    $invoice,
                    $fresh,
                    SubscriptionInvoice::STATUS_FAILED,
                    SubscriptionPayment::STATUS_FAILED,
                    $status->message ?? 'Pembayaran gagal dikonfirmasi gateway.',
                    true,
                ),
                GatewayStatus::EXPIRED => $this->failLocked(
                    $invoice,
                    $fresh,
                    SubscriptionInvoice::STATUS_EXPIRED,
                    SubscriptionPayment::STATUS_EXPIRED,
                    'Sesi pembayaran kedaluwarsa.',
                    true,
                ),
                GatewayStatus::CANCELED => $this->failLocked(
                    $invoice,
                    $fresh,
                    SubscriptionInvoice::STATUS_CANCELED,
                    SubscriptionPayment::STATUS_CANCELED,
                    'Pembayaran dibatalkan.',
                    true,
                ),
                default => $fresh,
            };
        });
    }

    /**
     * Konfirmasi manual oleh Super Admin untuk pemulihan. Invoice dikunci
     * untuk mencegah konfirmasi ganda.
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

            $payment = $this->pendingPayment($locked, $paymentId);

            $payment->update([
                'gateway_status' => $gatewayData['gateway_status'] ?? $payment->gateway_status,
                'gateway_reference' => $gatewayData['gateway_reference'] ?? $payment->gateway_reference,
            ]);

            return $this->settleLocked($locked, $payment, $systemActor);
        });
    }

    /**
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

            $payment = $this->pendingPayment($locked, $paymentId);

            $payment->update([
                'gateway_status' => $gatewayData['gateway_status'] ?? $payment->gateway_status,
                'gateway_reference' => $gatewayData['gateway_reference'] ?? $payment->gateway_reference,
            ]);

            return $this->failLocked(
                $locked,
                $payment,
                SubscriptionInvoice::STATUS_FAILED,
                SubscriptionPayment::STATUS_FAILED,
                $reason,
                $systemActor,
            );
        });
    }

    private function settleLocked(
        SubscriptionInvoice $invoice,
        SubscriptionPayment $payment,
        bool $systemActor,
    ): SubscriptionPayment {
        if ($invoice->status !== SubscriptionInvoice::STATUS_AWAITING_PAYMENT
            || $payment->status !== SubscriptionPayment::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'invoice' => 'Tagihan tidak dalam status menunggu pembayaran.',
            ]);
        }

        $payment->update([
            'status' => SubscriptionPayment::STATUS_PAID,
            'verified_at' => now(),
            'verified_by' => $systemActor ? null : auth()->id(),
            'paid_at' => now(),
        ]);

        $subscription = Subscription::withoutGlobalScope('tenant')
            ->whereKey($invoice->subscription_id)
            ->lockForUpdate()
            ->firstOrFail();

        $subscription->update([
            'status' => Subscription::STATUS_ACTIVE,
            'current_period_start' => $invoice->period_start,
            'current_period_end' => $invoice->period_end,
            'grace_until' => null,
        ]);

        $tenant = Tenant::query()->find($invoice->tenant_id);

        if ($tenant !== null && $tenant->status === Tenant::STATUS_SUSPENDED) {
            $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
        }

        $invoice->update(['status' => SubscriptionInvoice::STATUS_PAID]);

        $this->recordPaymentAudit('subscription.payment_succeeded', $payment, [
            'tenant_id' => $invoice->tenant_id,
            'invoice_number' => $invoice->invoice_number,
            'amount' => $payment->amount,
            'gateway' => $payment->gateway,
        ], $systemActor);

        $this->notifications->paymentSucceeded($invoice, $payment);

        return $payment;
    }

    private function failLocked(
        SubscriptionInvoice $invoice,
        SubscriptionPayment $payment,
        string $invoiceStatus,
        string $paymentStatus,
        string $reason,
        bool $systemActor,
    ): SubscriptionPayment {
        if ($invoice->status !== SubscriptionInvoice::STATUS_AWAITING_PAYMENT
            || $payment->status !== SubscriptionPayment::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'invoice' => 'Tagihan tidak dalam status menunggu pembayaran.',
            ]);
        }

        $payment->update([
            'status' => $paymentStatus,
            'rejection_reason' => $reason,
            'verified_at' => now(),
            'verified_by' => $systemActor ? null : auth()->id(),
        ]);

        $invoice->update([
            'status' => $invoiceStatus,
            'rejection_note' => $reason,
        ]);

        $subscription = Subscription::withoutGlobalScope('tenant')->findOrFail($invoice->subscription_id);
        $subscription->update([
            'status' => Subscription::STATUS_PAST_DUE,
            'grace_until' => $subscription->grace_until ?? now()->addDays($this->settings->graceDays()),
        ]);

        $this->recordPaymentAudit('subscription.payment_failed', $payment, [
            'tenant_id' => $invoice->tenant_id,
            'invoice_number' => $invoice->invoice_number,
            'gateway' => $payment->gateway,
            'reason' => $reason,
        ], $systemActor);

        $this->notifications->paymentFailed($invoice, $payment);

        return $payment;
    }

    private function refundLocked(
        SubscriptionInvoice $invoice,
        SubscriptionPayment $payment,
        GatewayStatus $status,
    ): SubscriptionPayment {
        $payment->update(array_merge($this->gatewayUpdates($status), [
            'status' => SubscriptionPayment::STATUS_REFUNDED,
            'rejection_reason' => 'Pembayaran direfund oleh gateway.',
        ]));

        $invoice->update([
            'status' => SubscriptionInvoice::STATUS_REFUNDED,
            'rejection_note' => 'Pembayaran direfund oleh gateway.',
        ]);

        Subscription::withoutGlobalScope('tenant')
            ->whereKey($invoice->subscription_id)
            ->update([
                'status' => Subscription::STATUS_PAST_DUE,
                'grace_until' => now()->addDays($this->settings->graceDays()),
            ]);

        $this->recordPaymentAudit('subscription.payment_refunded', $payment, [
            'tenant_id' => $invoice->tenant_id,
            'invoice_number' => $invoice->invoice_number,
            'gateway' => $payment->gateway,
        ], true);

        $this->notifications->paymentFailed($invoice, $payment);

        return $payment;
    }

    /**
     * @return array<string, mixed>
     */
    private function gatewayUpdates(GatewayStatus $status): array
    {
        $updates = [
            'gateway_status' => $status->rawStatus ?? $status->status,
            'gateway_checked_at' => now(),
        ];

        if ($status->transactionId !== null) {
            $updates['gateway_reference'] = $status->transactionId;
        }

        if ($status->checkoutId !== null) {
            $updates['gateway_checkout_id'] = $status->checkoutId;
        }

        return $updates;
    }

    private function pendingPayment(SubscriptionInvoice $invoice, ?int $paymentId): SubscriptionPayment
    {
        if ($invoice->status !== SubscriptionInvoice::STATUS_AWAITING_PAYMENT) {
            throw ValidationException::withMessages([
                'invoice' => 'Tagihan tidak dalam status menunggu pembayaran.',
            ]);
        }

        $query = SubscriptionPayment::withoutGlobalScope('tenant')
            ->where('invoice_id', $invoice->id)
            ->where('status', SubscriptionPayment::STATUS_PENDING);

        if ($paymentId !== null) {
            $query->whereKey($paymentId);
        }

        return $query->latest('id')->firstOrFail();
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

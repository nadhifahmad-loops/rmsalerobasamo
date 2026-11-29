<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Aturan tagihan langganan: invoice per periode, bukti bayar dari tenant,
 * dan verifikasi eksplisit oleh Super Admin. Tidak ada uang yang dianggap
 * diterima sebelum verifikasi.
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
     * Tenant mengirim bukti transfer. Nominal tidak diterima dari browser.
     */
    public function submitProof(
        SubscriptionInvoice $invoice,
        UploadedFile $proof,
        ?string $note,
    ): SubscriptionPayment {
        $tenantId = $this->context->requireId();
        $proofPath = Storage::disk('public')->putFile('subscription-proofs', $proof, 'public');

        if ($proofPath === false) {
            throw new RuntimeException('Gagal menyimpan bukti pembayaran.');
        }

        try {
            return DB::transaction(function () use ($invoice, $proofPath, $note, $tenantId): SubscriptionPayment {
                $locked = SubscriptionInvoice::query()
                    ->whereKey($invoice->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($locked->status, [
                    SubscriptionInvoice::STATUS_UNPAID,
                    SubscriptionInvoice::STATUS_REJECTED,
                ], true)) {
                    throw ValidationException::withMessages([
                        'proof' => 'Tagihan ini tidak menerima bukti pembayaran baru.',
                    ]);
                }

                $hasPending = SubscriptionPayment::query()
                    ->where('invoice_id', $locked->id)
                    ->where('status', SubscriptionPayment::STATUS_PENDING)
                    ->exists();

                if ($hasPending) {
                    throw ValidationException::withMessages([
                        'proof' => 'Bukti pembayaran sebelumnya masih menunggu verifikasi.',
                    ]);
                }

                $payment = SubscriptionPayment::query()->create([
                    'invoice_id' => $locked->id,
                    'payment_number' => $this->paymentNumber($tenantId),
                    'amount' => $locked->amount,
                    'payment_method' => 'TRANSFER',
                    'proof_path' => $proofPath,
                    'note' => $note,
                    'status' => SubscriptionPayment::STATUS_PENDING,
                    'submitted_at' => now(),
                ]);

                $locked->update([
                    'status' => SubscriptionInvoice::STATUS_PENDING_VERIFICATION,
                    'rejection_note' => null,
                ]);

                AuditLog::record('subscription.proof_submitted', 'subscription_payment', $payment->id, [
                    'invoice_number' => $locked->invoice_number,
                    'amount' => $payment->amount,
                ]);

                return $payment;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($proofPath);

            throw $exception;
        }
    }

    /**
     * Verifikasi pembayaran oleh Super Admin. Berjalan tanpa konteks tenant
     * dan mengunci baris invoice untuk mencegah approval ganda.
     */
    public function approvePayment(SubscriptionInvoice $invoice): SubscriptionPayment
    {
        return DB::transaction(function () use ($invoice): SubscriptionPayment {
            $locked = SubscriptionInvoice::withoutGlobalScope('tenant')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SubscriptionInvoice::STATUS_PENDING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan tidak dalam status menunggu verifikasi.',
                ]);
            }

            $payment = SubscriptionPayment::withoutGlobalScope('tenant')
                ->where('invoice_id', $locked->id)
                ->where('status', SubscriptionPayment::STATUS_PENDING)
                ->latest('id')
                ->firstOrFail();

            $payment->update([
                'status' => SubscriptionPayment::STATUS_PAID,
                'verified_at' => now(),
                'verified_by' => auth()->id(),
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

            AuditLog::recordPlatform('platform.subscription_payment_approved', 'subscription_payment', $payment->id, [
                'tenant_id' => $locked->tenant_id,
                'invoice_number' => $locked->invoice_number,
                'amount' => $payment->amount,
            ]);

            return $payment;
        });
    }

    public function rejectPayment(SubscriptionInvoice $invoice, string $reason): SubscriptionPayment
    {
        return DB::transaction(function () use ($invoice, $reason): SubscriptionPayment {
            $locked = SubscriptionInvoice::withoutGlobalScope('tenant')
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SubscriptionInvoice::STATUS_PENDING_VERIFICATION) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan tidak dalam status menunggu verifikasi.',
                ]);
            }

            $payment = SubscriptionPayment::withoutGlobalScope('tenant')
                ->where('invoice_id', $locked->id)
                ->where('status', SubscriptionPayment::STATUS_PENDING)
                ->latest('id')
                ->firstOrFail();

            $payment->update([
                'status' => SubscriptionPayment::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'verified_at' => now(),
                'verified_by' => auth()->id(),
            ]);

            $locked->update([
                'status' => SubscriptionInvoice::STATUS_REJECTED,
                'rejection_note' => $reason,
            ]);

            AuditLog::recordPlatform('platform.subscription_payment_rejected', 'subscription_payment', $payment->id, [
                'tenant_id' => $locked->tenant_id,
                'invoice_number' => $locked->invoice_number,
            ]);

            return $payment;
        });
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

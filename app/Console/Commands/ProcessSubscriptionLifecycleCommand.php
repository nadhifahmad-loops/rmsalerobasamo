<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Services\SubscriptionNotificationService;
use App\Support\BillingSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ProcessSubscriptionLifecycleCommand extends Command
{
    protected $signature = 'subscriptions:process-lifecycle';

    protected $description = 'Kirim pengingat dan terapkan akhir masa tenggang langganan';

    public function handle(
        BillingSettings $settings,
        SubscriptionNotificationService $notifications,
    ): int {
        $reminders = $this->sendReminders($notifications);
        $expired = $this->expireGracePeriod($settings, $notifications);

        $this->info('Pengingat dikirim: '.$reminders.'. Langganan berakhir: '.$expired.'.');

        return self::SUCCESS;
    }

    private function sendReminders(SubscriptionNotificationService $notifications): int
    {
        $invoices = SubscriptionInvoice::withoutGlobalScope('tenant')
            ->where('status', SubscriptionInvoice::STATUS_PENDING)
            ->whereNull('reminder_sent_at')
            ->where('due_at', '<=', now()->addDay())
            ->orderBy('id')
            ->get();

        $sent = 0;

        foreach ($invoices as $invoice) {
            try {
                DB::transaction(function () use ($invoice, $notifications, &$sent): void {
                    $locked = SubscriptionInvoice::withoutGlobalScope('tenant')
                        ->whereKey($invoice->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->status !== SubscriptionInvoice::STATUS_PENDING
                        || $locked->reminder_sent_at !== null) {
                        return;
                    }

                    $notifications->invoiceReminder($locked);
                    $locked->update(['reminder_sent_at' => now()]);
                    $sent++;
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }

    private function expireGracePeriod(
        BillingSettings $settings,
        SubscriptionNotificationService $notifications,
    ): int {
        $subscriptions = Subscription::withoutGlobalScope('tenant')
            ->where('status', Subscription::STATUS_PAST_DUE)
            ->where('grandfathered', false)
            ->orderBy('id')
            ->get();

        $expired = 0;

        foreach ($subscriptions as $subscription) {
            try {
                $didExpire = DB::transaction(function () use ($subscription, $settings, $notifications): bool {
                    $locked = Subscription::withoutGlobalScope('tenant')
                        ->whereKey($subscription->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($locked->status !== Subscription::STATUS_PAST_DUE || $locked->grandfathered) {
                        return false;
                    }

                    $graceEnd = $locked->grace_until;

                    if ($graceEnd === null) {
                        $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')
                            ->where('subscription_id', $locked->id)
                            ->whereIn('status', [
                                SubscriptionInvoice::STATUS_PENDING,
                                SubscriptionInvoice::STATUS_AWAITING_PAYMENT,
                                SubscriptionInvoice::STATUS_FAILED,
                                SubscriptionInvoice::STATUS_EXPIRED,
                            ])
                            ->orderByDesc('id')
                            ->first();

                        $base = $invoice?->due_at ?? $locked->current_period_end ?? $locked->trial_ends_at;

                        if ($base === null) {
                            return false;
                        }

                        $graceEnd = $base->copy()->addDays($settings->graceDays());
                    }

                    if ($graceEnd->greaterThan(now())) {
                        return false;
                    }

                    $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')
                        ->where('subscription_id', $locked->id)
                        ->whereIn('status', [
                            SubscriptionInvoice::STATUS_PENDING,
                            SubscriptionInvoice::STATUS_AWAITING_PAYMENT,
                            SubscriptionInvoice::STATUS_FAILED,
                            SubscriptionInvoice::STATUS_EXPIRED,
                        ])
                        ->orderByDesc('id')
                        ->first();

                    $locked->update([
                        'status' => Subscription::STATUS_EXPIRED,
                        'grace_until' => null,
                    ]);

                    Tenant::query()
                        ->whereKey($locked->tenant_id)
                        ->where('status', Tenant::STATUS_ACTIVE)
                        ->update(['status' => Tenant::STATUS_SUSPENDED]);

                    SubscriptionInvoice::withoutGlobalScope('tenant')
                        ->where('subscription_id', $locked->id)
                        ->whereIn('status', [
                            SubscriptionInvoice::STATUS_PENDING,
                            SubscriptionInvoice::STATUS_AWAITING_PAYMENT,
                            SubscriptionInvoice::STATUS_FAILED,
                            SubscriptionInvoice::STATUS_EXPIRED,
                        ])
                        ->update(['status' => SubscriptionInvoice::STATUS_EXPIRED]);

                    AuditLog::recordSystem('subscription.expired', 'subscription', $locked->id, [
                        'tenant_id' => $locked->tenant_id,
                        'grace_until' => $graceEnd->toDateTimeString(),
                    ]);

                    if ($invoice !== null) {
                        $notifications->subscriptionExpired($invoice);
                    }

                    return true;
                });

                $expired += $didExpire ? 1 : 0;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $expired;
    }
}

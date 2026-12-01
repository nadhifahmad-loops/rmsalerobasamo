<?php

namespace App\Console\Commands;

use App\Models\PaymentGatewayTransaction;
use App\Models\SubscriptionPayment;
use App\Services\Gateways\GatewayRegistry;
use App\Services\Gateways\GatewayStatus;
use App\Services\SubscriptionBillingService;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

final class ReconcileGatewayPaymentsCommand extends Command
{
    protected $signature = 'subscriptions:reconcile-gateway {--gateway=} {--days=7}';

    protected $description = 'Sinkronkan status pembayaran gateway yang masih tertunda';

    public function handle(
        SubscriptionBillingService $billing,
        GatewayRegistry $registry,
    ): int {
        $requested = (string) $this->option('gateway');

        try {
            $gateways = $requested !== ''
                ? [$registry->resolve($requested)]
                : array_map(fn (string $name) => $registry->resolve($name), $registry->names());
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $checked = 0;
        $failed = 0;

        foreach ($gateways as $gateway) {
            $payments = SubscriptionPayment::withoutGlobalScope('tenant')
                ->where('gateway', $gateway->name())
                ->where('status', SubscriptionPayment::STATUS_PENDING)
                ->whereNotNull('gateway_checkout_id')
                ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
                ->orderBy('id')
                ->get();

            foreach ($payments as $payment) {
                $checked++;

                try {
                    $status = $gateway->fetchStatus(
                        (string) $payment->gateway_checkout_id,
                        (string) $payment->gateway_order_id,
                    );

                    if ($status === null) {
                        $failed++;

                        continue;
                    }

                    if ($status->amount !== null && $status->amount !== (int) $payment->amount) {
                        $failed++;
                        $this->warn('Nominal status gateway tidak cocok untuk '.$payment->payment_number);

                        continue;
                    }

                    if ($status->currency !== null
                        && strtoupper($status->currency) !== (string) config('billing.currency')) {
                        $failed++;

                        continue;
                    }

                    if ($status->status !== GatewayStatus::PENDING) {
                        $billing->applyGatewayStatus($payment, $status);
                    } else {
                        $payment->update([
                            'gateway_status' => $status->rawStatus ?? $status->status,
                            'gateway_checked_at' => now(),
                        ]);
                    }

                    PaymentGatewayTransaction::query()->updateOrCreate([
                        'gateway' => $gateway->name(),
                        'reference_id' => $status->referenceId ?? (string) $payment->gateway_order_id,
                        'type' => 'status_check',
                    ], [
                        'tenant_id' => $payment->tenant_id,
                        'subscription_payment_id' => $payment->id,
                        'gateway_transaction_id' => $status->transactionId,
                        'gateway_checkout_id' => $status->checkoutId ?? $payment->gateway_checkout_id,
                        'status' => $status->status,
                        'amount' => $status->amount ?? $payment->amount,
                        'currency' => $status->currency ?? config('billing.currency'),
                        'channel' => $status->channel,
                        'occurred_at' => now(),
                    ]);

                    PaymentGatewayTransaction::query()
                        ->where('gateway', $gateway->name())
                        ->where('reference_id', $payment->gateway_order_id)
                        ->where('type', 'checkout')
                        ->update(['status' => $status->status]);
                } catch (Throwable $exception) {
                    $failed++;
                    report($exception);
                }
            }
        }

        $label = $requested !== '' ? $requested : 'semua gateway';
        $this->info('Pembayaran '.$label.' diperiksa: '.$checked.' dari '.$checked.'.');

        if ($failed > 0) {
            $this->warn('Gagal diproses: '.$failed.'.');
        }

        return self::SUCCESS;
    }
}

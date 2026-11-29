<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPayment;
use App\Services\MidtransGateway;
use App\Services\SubscriptionBillingService;
use Illuminate\Console\Command;

final class ReconcileMidtransPaymentsCommand extends Command
{
    protected $signature = 'subscriptions:reconcile-midtrans {--days=7}';

    protected $description = 'Sinkronkan status pembayaran Midtrans yang masih tertunda';

    public function handle(SubscriptionBillingService $billing, MidtransGateway $gateway): int
    {
        $payments = SubscriptionPayment::withoutGlobalScope('tenant')
            ->where('gateway', SubscriptionPayment::GATEWAY_MIDTRANS)
            ->where('status', SubscriptionPayment::STATUS_PENDING)
            ->whereNotNull('gateway_order_id')
            ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
            ->orderBy('id')
            ->get();

        $checked = 0;

        foreach ($payments as $payment) {
            $orderId = (string) $payment->gateway_order_id;
            $status = $gateway->fetchStatus($orderId);

            if ($status === null) {
                $this->warn('Status Midtrans tidak tersedia untuk '.$orderId.'.');

                continue;
            }

            if ($gateway->amount($status) !== $payment->amount) {
                $this->warn('Nominal Midtrans tidak cocok untuk '.$orderId.'.');

                continue;
            }

            $billing->applyGatewayStatus(
                $payment,
                $gateway->status($status),
                $gateway->isSuccess($status),
                $gateway->isFailure($status),
                $gateway->reference($status),
                $gateway->message($status),
            );

            $checked++;
        }

        $this->info('Pembayaran Midtrans diperiksa: '.$checked.' dari '.$payments->count().'.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\SubscriptionBillingService;
use Illuminate\Console\Command;

final class GenerateSubscriptionInvoicesCommand extends Command
{
    protected $signature = 'subscriptions:generate-invoices';

    protected $description = 'Membuat invoice langganan untuk trial yang habis dan periode yang lewat';

    public function handle(SubscriptionBillingService $billing): int
    {
        $result = $billing->generateDueInvoices();

        $this->info(sprintf(
            'Invoice dibuat: %d; gagal: %d.',
            $result['created'],
            $result['failed'],
        ));

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}

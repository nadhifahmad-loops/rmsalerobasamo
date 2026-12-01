<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use App\Services\Gateways\GatewayRegistry;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\RedirectResponse;

final class PayInvoiceController extends Controller
{
    public function __construct(
        private readonly SubscriptionBillingService $billing,
        private readonly GatewayRegistry $gateways,
    ) {}

    public function __invoke(SubscriptionInvoice $invoice): RedirectResponse
    {
        $result = $this->billing->initiateGatewayPayment(
            $invoice,
            $this->gateways->default(),
        );

        return redirect()->away($result['redirect_url']);
    }
}

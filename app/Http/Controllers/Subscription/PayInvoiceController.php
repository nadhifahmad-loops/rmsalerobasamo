<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use App\Services\MidtransGateway;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\RedirectResponse;

final class PayInvoiceController extends Controller
{
    public function __construct(
        private readonly SubscriptionBillingService $billing,
        private readonly MidtransGateway $gateway,
    ) {}

    public function __invoke(SubscriptionInvoice $invoice): RedirectResponse
    {
        $result = $this->billing->initiateGatewayPayment($invoice, $this->gateway);

        return redirect()->away($result['redirect_url']);
    }
}

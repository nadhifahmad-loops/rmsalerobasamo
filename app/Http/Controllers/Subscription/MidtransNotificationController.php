<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Services\MidtransGateway;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class MidtransNotificationController extends Controller
{
    public function __construct(
        private readonly SubscriptionBillingService $billing,
        private readonly MidtransGateway $gateway,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        if (! $this->gateway->verifyNotification($payload)) {
            Log::warning('Notifikasi Midtrans ditolak: signature tidak valid.', [
                'order_id' => $this->gateway->orderId($payload),
            ]);

            return response()->json(['status' => 'invalid_signature'], 403);
        }

        $orderId = $this->gateway->orderId($payload);
        $payment = SubscriptionPayment::withoutGlobalScope('tenant')
            ->where('gateway', SubscriptionPayment::GATEWAY_MIDTRANS)
            ->where('gateway_order_id', $orderId)
            ->first();

        if ($payment === null) {
            return response()->json(['status' => 'ignored']);
        }

        $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($payment->invoice_id);

        if ($this->gateway->amount($payload) !== $invoice->amount) {
            Log::warning('Notifikasi Midtrans ditolak: nominal tidak cocok.', [
                'order_id' => $orderId,
                'invoice_id' => $invoice->id,
            ]);

            return response()->json(['status' => 'amount_mismatch'], 422);
        }

        $this->billing->applyGatewayStatus(
            $payment,
            $this->gateway->status($payload),
            $this->gateway->isSuccess($payload),
            $this->gateway->isFailure($payload),
            $this->gateway->reference($payload),
            $this->gateway->message($payload),
        );

        return response()->json(['status' => 'ok']);
    }
}

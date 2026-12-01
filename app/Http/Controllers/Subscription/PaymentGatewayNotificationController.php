<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Services\Gateways\GatewayRegistry;
use App\Services\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class PaymentGatewayNotificationController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly PaymentWebhookService $webhooks,
    ) {}

    public function __invoke(Request $request, string $gateway): JsonResponse
    {
        try {
            $adapter = $this->gateways->resolve($gateway);
        } catch (InvalidArgumentException) {
            abort(404, 'Gateway tidak dikenal.');
        }

        $result = $this->webhooks->handle($adapter, $request);

        return response()->json(['status' => $result['status']], $result['http']);
    }
}

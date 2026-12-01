<?php

namespace App\Services;

use App\Services\Gateways\GatewayCheckout;
use App\Services\Gateways\GatewayCheckoutRequest;
use App\Services\Gateways\GatewayStatus;
use App\Services\Gateways\PaymentGateway;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Adapter Midtrans. Disimpan sebagai implementasi kedua untuk membuktikan
 * bahwa logika tagihan tidak terikat pada provider tertentu.
 */
final class MidtransGateway implements PaymentGateway
{
    private const GATEWAY_NAME = 'midtrans';

    private readonly string $serverKey;

    private readonly string $apiUrl;

    private readonly string $snapUrl;

    private readonly ?string $merchantId;

    public function __construct()
    {
        $serverKey = (string) config('services.midtrans.server_key');

        if ($serverKey === '') {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        $production = (bool) config('services.midtrans.is_production');
        $merchantId = (string) config('services.midtrans.merchant_id');
        $this->serverKey = $serverKey;
        $this->apiUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $this->snapUrl = $production ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $this->merchantId = $merchantId !== '' ? $merchantId : null;
    }

    public function name(): string
    {
        return self::GATEWAY_NAME;
    }

    public function createCheckout(GatewayCheckoutRequest $request): GatewayCheckout
    {
        $response = Http::withBasicAuth($this->serverKey, '')
            ->timeout(15)
            ->post($this->snapUrl.'/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $request->referenceId,
                    'gross_amount' => $request->amount,
                ],
                'item_details' => [[
                    'id' => $request->referenceId,
                    'name' => $request->description,
                    'price' => $request->amount,
                    'quantity' => 1,
                ]],
                'customer_details' => [
                    'first_name' => $request->customerName,
                    'email' => $request->customerEmail,
                ],
                'expiry' => [
                    'unit' => 'hours',
                    'duration' => 24,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Midtrans menolak permintaan pembayaran (HTTP '.$response->status().').');
        }

        $redirectUrl = (string) ($response->json('redirect_url') ?? '');

        if ($redirectUrl === '') {
            throw new RuntimeException('Midtrans tidak mengembalikan redirect_url.');
        }

        return new GatewayCheckout($request->referenceId, $redirectUrl);
    }

    public function fetchStatus(string $checkoutId, string $referenceId): ?GatewayStatus
    {
        $response = Http::withBasicAuth($this->serverKey, '')
            ->timeout(15)
            ->get($this->apiUrl.'/v2/'.rawurlencode($checkoutId).'/status');

        if ($response->notFound()) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Gagal memeriksa status Midtrans (HTTP '.$response->status().').');
        }

        $data = $response->json();

        return is_array($data) ? $this->parseWebhook($data) : null;
    }

    public function verifyWebhook(array $payload, array $headers): bool
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($signature === '' || ! in_array($statusCode, ['00', '200'], true)) {
            return false;
        }

        if ($this->merchantId !== null) {
            $merchantId = (string) ($payload['merchant_id'] ?? '');

            if ($merchantId === '' || ! hash_equals($this->merchantId, $merchantId)) {
                return false;
            }
        }

        $currency = strtoupper((string) ($payload['currency'] ?? 'IDR'));

        if ($currency !== 'IDR') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$this->serverKey);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): ?GatewayStatus
    {
        $status = (string) ($payload['transaction_status'] ?? '');
        $reference = $this->nullableString($payload['transaction_id'] ?? null);
        $amount = $this->nullableInt($payload['gross_amount'] ?? null);
        $channel = $this->nullableString($payload['payment_type'] ?? null);
        $message = $this->nullableString($payload['status_message'] ?? null);

        $normalized = match ($status) {
            'settlement' => GatewayStatus::SUCCEEDED,
            'capture' => ($payload['fraud_status'] ?? 'accept') === 'accept'
                ? GatewayStatus::SUCCEEDED
                : GatewayStatus::FAILED,
            'expire' => GatewayStatus::EXPIRED,
            'cancel', 'deny' => GatewayStatus::FAILED,
            'refund' => GatewayStatus::REFUNDED,
            'pending' => GatewayStatus::PENDING,
            default => null,
        };

        if ($normalized === null) {
            return null;
        }

        return new GatewayStatus(
            referenceId: $this->nullableString($payload['order_id'] ?? null),
            status: $normalized,
            transactionId: $reference,
            checkoutId: $this->nullableString($payload['order_id'] ?? null),
            amount: $amount,
            currency: strtoupper((string) ($payload['currency'] ?? 'IDR')),
            channel: $channel,
            message: $message,
            rawStatus: $status,
        );
    }

    public function webhookEventKey(array $payload): string
    {
        $identity = [
            $this->name(),
            (string) ($payload['order_id'] ?? ''),
            (string) ($payload['transaction_id'] ?? ''),
            (string) ($payload['transaction_status'] ?? ''),
            (string) ($payload['status_code'] ?? ''),
            (string) ($payload['signature_key'] ?? ''),
        ];

        return hash('sha256', implode('|', $identity));
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}

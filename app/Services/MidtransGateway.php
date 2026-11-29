<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Satu-satunya tempat yang berbicara dengan Midtrans. Kredensial dibaca dari
 * konfigurasi dan tidak pernah dikirim ke browser atau ditulis ke log.
 */
final class MidtransGateway
{
    private const GATEWAY_NAME = 'midtrans';

    private const SUCCESS_STATUSES = ['settlement', 'capture'];

    private const FAILURE_STATUSES = ['expire', 'cancel', 'deny'];

    private string $serverKey;

    private string $snapUrl;

    private string $apiUrl;

    public function __construct()
    {
        $serverKey = (string) config('services.midtrans.server_key');

        if ($serverKey === '') {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        $production = (bool) config('services.midtrans.is_production');
        $this->serverKey = $serverKey;
        $this->snapUrl = $production ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $this->apiUrl = $production ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    public function name(): string
    {
        return self::GATEWAY_NAME;
    }

    /**
     * @return array{redirect_url: string}
     */
    public function createCharge(string $orderId, int $amount, string $planName, string $customerName): array
    {
        $response = Http::withBasicAuth($this->serverKey, '')
            ->timeout(15)
            ->post($this->snapUrl.'/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $amount,
                ],
                'item_details' => [[
                    'id' => $orderId,
                    'name' => $planName,
                    'price' => $amount,
                    'quantity' => 1,
                ]],
                'customer_details' => [
                    'first_name' => $customerName,
                ],
                'expiry' => [
                    'unit' => 'hours',
                    'duration' => 24,
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Midtrans menolak permintaan pembayaran (HTTP '.$response->status().').');
        }

        $redirectUrl = (string) $response->json('redirect_url');

        if ($redirectUrl === '') {
            throw new RuntimeException('Midtrans tidak mengembalikan redirect_url.');
        }

        return ['redirect_url' => $redirectUrl];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function verifyNotification(array $payload): bool
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($signature === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$this->serverKey);

        return hash_equals($expected, $signature);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchStatus(string $orderId): ?array
    {
        $response = Http::withBasicAuth($this->serverKey, '')
            ->timeout(15)
            ->get($this->apiUrl.'/v2/'.rawurlencode($orderId).'/status');

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function orderId(array $payload): string
    {
        return (string) ($payload['order_id'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function amount(array $payload): ?int
    {
        $value = $payload['gross_amount'] ?? null;

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function status(array $payload): string
    {
        return (string) ($payload['transaction_status'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function isSuccess(array $payload): bool
    {
        $status = $this->status($payload);

        if ($status === 'capture') {
            return ($payload['fraud_status'] ?? 'accept') === 'accept';
        }

        return in_array($status, self::SUCCESS_STATUSES, true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function isFailure(array $payload): bool
    {
        return in_array($this->status($payload), self::FAILURE_STATUSES, true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function reference(array $payload): ?string
    {
        $reference = $payload['transaction_id'] ?? null;

        return is_scalar($reference) && (string) $reference !== '' ? (string) $reference : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function message(array $payload): ?string
    {
        $message = $payload['status_message'] ?? null;

        return is_string($message) && $message !== '' ? $message : null;
    }
}

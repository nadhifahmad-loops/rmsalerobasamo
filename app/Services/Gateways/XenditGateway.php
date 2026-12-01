<?php

namespace App\Services\Gateways;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Adapter untuk Xendit Payment Session dan webhook terkait.
 *
 * Endpoint, field, dan status di kelas ini mengikuti dokumentasi resmi Xendit:
 * POST /sessions, GET /sessions/{session_id}, dan webhook payment session,
 * payment, serta refund. Kredensial tidak pernah dikirim ke browser.
 */
final class XenditGateway implements PaymentGateway
{
    private const GATEWAY_NAME = 'xendit';

    private readonly string $secretKey;

    private readonly string $baseUrl;

    private readonly string $callbackToken;

    private readonly ?string $businessId;

    public function __construct()
    {
        $secretKey = (string) config('services.xendit.secret_key');

        if ($secretKey === '') {
            throw new RuntimeException('XENDIT_SECRET_KEY belum dikonfigurasi.');
        }

        $this->secretKey = $secretKey;
        $this->baseUrl = rtrim((string) config('services.xendit.base_url'), '/');
        $this->callbackToken = (string) config('services.xendit.callback_token');
        $businessId = (string) config('services.xendit.business_id');
        $this->businessId = $businessId !== '' ? $businessId : null;
    }

    public function name(): string
    {
        return self::GATEWAY_NAME;
    }

    public function createCheckout(GatewayCheckoutRequest $request): GatewayCheckout
    {
        $payload = [
            'reference_id' => $request->referenceId,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => $request->amount,
            'currency' => $request->currency,
            'country' => 'ID',
            'description' => Str::limit($request->description, 180),
            'customer' => [
                'reference_id' => $request->customerReference,
                'type' => 'INDIVIDUAL',
                'individual_detail' => [
                    'given_names' => $this->sanitizeName($request->customerName),
                ],
            ],
            'metadata' => $request->metadata,
        ];

        if ($request->customerEmail !== null && $request->customerEmail !== '') {
            $payload['customer']['email'] = $request->customerEmail;
        }

        if ($request->returnUrl !== null && $request->returnUrl !== '') {
            $payload['success_return_url'] = $request->returnUrl;
        }

        if ($request->cancelUrl !== null && $request->cancelUrl !== '') {
            $payload['cancel_return_url'] = $request->cancelUrl;
        }

        $response = Http::withBasicAuth($this->secretKey, '')
            ->timeout(15)
            ->post($this->baseUrl.'/sessions', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Xendit menolak permintaan pembayaran (HTTP '.$response->status().').');
        }

        $sessionId = (string) ($response->json('payment_session_id') ?? '');
        $redirectUrl = (string) ($response->json('payment_link_url') ?? '');

        if ($sessionId === '' || $redirectUrl === '') {
            throw new RuntimeException('Xendit tidak mengembalikan payment_session_id atau payment_link_url.');
        }

        $expiresAt = $this->parseTimestamp($response->json('expires_at'));

        return new GatewayCheckout($sessionId, $redirectUrl, $expiresAt);
    }

    public function fetchStatus(string $checkoutId, string $referenceId): ?GatewayStatus
    {
        $response = Http::withBasicAuth($this->secretKey, '')
            ->timeout(15)
            ->get($this->baseUrl.'/sessions/'.rawurlencode($checkoutId));

        if ($response->notFound()) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Gagal memeriksa status Xendit (HTTP '.$response->status().').');
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        $rawStatus = (string) ($data['status'] ?? '');

        return new GatewayStatus(
            referenceId: (string) ($data['reference_id'] ?? $referenceId),
            status: $this->mapSessionStatus($rawStatus),
            transactionId: $this->nullableString($data['payment_id'] ?? null),
            checkoutId: (string) ($data['payment_session_id'] ?? $checkoutId),
            amount: $this->nullableInt($data['amount'] ?? null),
            currency: $this->nullableString($data['currency'] ?? null),
            rawStatus: $rawStatus,
        );
    }

    public function verifyWebhook(array $payload, array $headers): bool
    {
        if ($this->callbackToken === '') {
            throw new RuntimeException('XENDIT_CALLBACK_TOKEN belum dikonfigurasi.');
        }

        $token = '';

        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === 'x-callback-token' && is_string($value)) {
                $token = $value;
                break;
            }
        }

        if ($token === '' || ! hash_equals($this->callbackToken, $token)) {
            return false;
        }

        if ($this->businessId !== null) {
            $businessId = (string) ($payload['business_id'] ?? '');

            if ($businessId === '' || ! hash_equals($this->businessId, $businessId)) {
                return false;
            }
        }

        return true;
    }

    public function parseWebhook(array $payload): ?GatewayStatus
    {
        $event = (string) ($payload['event'] ?? '');
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        $rawStatus = (string) ($data['status'] ?? '');
        $amount = $this->nullableInt($data['amount'] ?? $data['request_amount'] ?? null);
        $currency = $this->nullableString($data['currency'] ?? null);
        $channel = $this->nullableString($data['channel_code'] ?? null);
        $referenceId = $this->nullableString($data['reference_id'] ?? null);
        $paymentId = $this->nullableString($data['payment_id'] ?? null);
        $checkoutId = $this->nullableString($data['payment_session_id'] ?? null);
        $message = $this->nullableString($data['failure_code'] ?? null);

        return match ($event) {
            'payment_session.completed' => new GatewayStatus(
                referenceId: $referenceId,
                status: GatewayStatus::SUCCEEDED,
                transactionId: $paymentId,
                checkoutId: $checkoutId,
                amount: $amount,
                currency: $currency,
                channel: $channel,
                rawStatus: $rawStatus,
            ),
            'payment_session.expired' => new GatewayStatus(
                referenceId: $referenceId,
                status: GatewayStatus::EXPIRED,
                checkoutId: $checkoutId,
                amount: $amount,
                currency: $currency,
                rawStatus: $rawStatus,
            ),
            'payment.capture' => $rawStatus === 'SUCCEEDED' ? new GatewayStatus(
                referenceId: $referenceId,
                status: GatewayStatus::SUCCEEDED,
                transactionId: $paymentId,
                checkoutId: $this->nullableString($data['payment_request_id'] ?? null),
                amount: $amount,
                currency: $currency,
                channel: $channel,
                rawStatus: $rawStatus,
            ) : null,
            'payment.failure' => new GatewayStatus(
                referenceId: $referenceId,
                status: $rawStatus === 'EXPIRED' ? GatewayStatus::EXPIRED : GatewayStatus::FAILED,
                transactionId: $paymentId,
                amount: $amount,
                currency: $currency,
                channel: $channel,
                message: $message,
                rawStatus: $rawStatus,
            ),
            'refund.succeeded' => new GatewayStatus(
                referenceId: null,
                status: GatewayStatus::REFUNDED,
                transactionId: $paymentId,
                amount: $amount,
                currency: $currency,
                channel: $channel,
                rawStatus: $rawStatus,
            ),
            default => null,
        };
    }

    public function webhookEventKey(array $payload): string
    {
        $data = $payload['data'] ?? [];
        $identity = [
            $this->name(),
            (string) ($payload['event'] ?? ''),
            (string) ($payload['business_id'] ?? ''),
            (string) ($payload['created'] ?? ''),
            is_array($data) ? (string) ($data['payment_session_id'] ?? '') : '',
            is_array($data) ? (string) ($data['payment_id'] ?? '') : '',
            is_array($data) ? (string) ($data['refund_id'] ?? '') : '',
            is_array($data) ? (string) ($data['reference_id'] ?? '') : '',
            is_array($data) ? (string) ($data['status'] ?? '') : '',
        ];

        return hash('sha256', implode('|', $identity));
    }

    private function mapSessionStatus(string $status): string
    {
        return match ($status) {
            'ACTIVE', 'PENDING' => GatewayStatus::PENDING,
            'COMPLETED' => GatewayStatus::SUCCEEDED,
            'EXPIRED' => GatewayStatus::EXPIRED,
            'CANCELED' => GatewayStatus::CANCELED,
            default => GatewayStatus::FAILED,
        };
    }

    private function sanitizeName(string $name): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9 ]+/', ' ', Str::ascii($name)) ?? '';
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));

        return $clean !== '' ? $clean : 'Customer';
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function nullableInt(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function parseTimestamp(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}

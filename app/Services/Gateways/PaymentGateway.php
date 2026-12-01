<?php

namespace App\Services\Gateways;

interface PaymentGateway
{
    /**
     * Nama gateway yang disimpan di subscription_payments.
     */
    public function name(): string;

    public function createCheckout(GatewayCheckoutRequest $request): GatewayCheckout;

    public function fetchStatus(string $checkoutId, string $referenceId): ?GatewayStatus;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string|null>  $headers
     */
    public function verifyWebhook(array $payload, array $headers): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhook(array $payload): ?GatewayStatus;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function webhookEventKey(array $payload): string;
}

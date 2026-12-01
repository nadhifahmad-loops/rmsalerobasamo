<?php

namespace App\Services\Gateways;

final readonly class GatewayCheckoutRequest
{
    /**
     * @param  array<string, string|int>  $metadata
     */
    public function __construct(
        public string $referenceId,
        public int $amount,
        public string $currency,
        public string $description,
        public string $customerReference,
        public string $customerName,
        public ?string $customerEmail = null,
        public ?string $returnUrl = null,
        public ?string $cancelUrl = null,
        public array $metadata = [],
    ) {}
}

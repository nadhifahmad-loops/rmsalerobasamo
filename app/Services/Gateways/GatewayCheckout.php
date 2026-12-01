<?php

namespace App\Services\Gateways;

use Carbon\CarbonInterface;

final readonly class GatewayCheckout
{
    public function __construct(
        public string $checkoutId,
        public string $redirectUrl,
        public ?CarbonInterface $expiresAt = null,
    ) {}
}

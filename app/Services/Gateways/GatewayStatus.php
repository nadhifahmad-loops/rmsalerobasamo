<?php

namespace App\Services\Gateways;

/**
 * Status yang sudah dinormalisasi lintas provider. Nilai status memakai
 * kosakata aplikasi, bukan kosakata gateway.
 */
final readonly class GatewayStatus
{
    public const PENDING = 'pending';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const CANCELED = 'canceled';

    public const REFUNDED = 'refunded';

    public function __construct(
        public ?string $referenceId,
        public string $status,
        public ?string $transactionId = null,
        public ?string $checkoutId = null,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $channel = null,
        public ?string $message = null,
        public ?string $rawStatus = null,
    ) {}
}

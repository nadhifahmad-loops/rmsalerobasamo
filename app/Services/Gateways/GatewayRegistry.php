<?php

namespace App\Services\Gateways;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Satu tempat untuk memilih provider. Service tagihan tidak boleh mengetahui
 * nama class gateway tertentu.
 */
final class GatewayRegistry
{
    public function __construct(private readonly Container $container) {}

    public function default(): PaymentGateway
    {
        $name = (string) config('billing.gateway', 'xendit');

        return $this->resolve($name);
    }

    public function resolve(string $name): PaymentGateway
    {
        $class = config('billing.gateways.'.$name);

        if (! is_string($class) || ! is_a($class, PaymentGateway::class, true)) {
            throw new InvalidArgumentException('Gateway tagihan tidak dikenal: '.$name);
        }

        $gateway = $this->container->make($class);

        if (! $gateway instanceof PaymentGateway) {
            throw new InvalidArgumentException('Gateway tagihan tidak valid: '.$name);
        }

        return $gateway;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $gateways = config('billing.gateways', []);

        return is_array($gateways) ? array_values(array_map('strval', array_keys($gateways))) : [];
    }
}

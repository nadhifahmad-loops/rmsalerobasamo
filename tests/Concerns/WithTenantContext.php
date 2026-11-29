<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;

trait WithTenantContext
{
    /**
     * Jalankan callback dengan tenant lain, lalu kembalikan konteks semula.
     */
    protected function withTenant(Tenant $tenant, Closure $callback): mixed
    {
        $context = app(TenantContext::class);
        $previous = $context->tenant();

        $context->set($tenant);

        try {
            return $callback();
        } finally {
            $context->set($previous);
        }
    }

    protected function legacyTenant(): Tenant
    {
        return Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    }
}

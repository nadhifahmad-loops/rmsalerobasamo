<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Global scope + guard penulisan untuk setiap tabel milik tenant.
 *
 * Fail-closed: bila konteks tidak ada, query dan create ditolak. Kode platform
 * yang memang perlu lintas tenant harus memakai withoutGlobalScope secara
 * eksplisit dan tercatat dalam test.
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId === null) {
                throw new RuntimeException(
                    'Tenant context is required to query '.static::class.'.'
                );
            }

            $builder->where($builder->getModel()->qualifyColumn('tenant_id'), $tenantId);
        });

        static::creating(function (Model $model): void {
            $tenantId = static::requireTenantIdFor('create');

            if ($model->tenant_id === null) {
                $model->tenant_id = $tenantId;

                return;
            }

            static::assertSameTenant($model, $tenantId, 'create');
        });

        // Eloquent save() tidak memakai global scope, sehingga tenant_id harus
        // dikunci juga saat update untuk mencegah model dipindah ke tenant lain.
        static::updating(function (Model $model): void {
            if (! $model->isDirty('tenant_id')) {
                return;
            }

            $tenantId = static::requireTenantIdFor('update');

            static::assertSameTenant($model, $tenantId, 'update');
        });
    }

    protected static function requireTenantIdFor(string $operation): int
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null) {
            throw new RuntimeException(
                'Tenant context is required to '.$operation.' '.static::class.'.'
            );
        }

        return $tenantId;
    }

    protected static function assertSameTenant(Model $model, int $tenantId, string $operation): void
    {
        if ((int) $model->tenant_id !== $tenantId) {
            throw new RuntimeException(
                'Cannot '.$operation.' '.static::class.' for a different tenant.'
            );
        }
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}

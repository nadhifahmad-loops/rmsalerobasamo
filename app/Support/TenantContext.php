<?php

namespace App\Support;

use App\Models\Tenant;
use RuntimeException;

/**
 * Konteks tenant untuk satu request/process.
 *
 * Semua model milik tenant menolak query bila konteks kosong. Akun platform
 * sengaja tidak memiliki tenant dan hanya boleh mengakses area /platform.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function requireId(): int
    {
        $id = $this->id();

        if ($id === null) {
            throw new RuntimeException('Tenant context is required for this operation.');
        }

        return $id;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }
}

<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    public const LEGACY_SLUG = 'rm-salero-basamo-jati';

    /**
     * Seed tenant awal hasil migrasi data lama dan jadikan konteks aktif
     * untuk seeder lain yang dijalankan setelahnya.
     */
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => self::LEGACY_SLUG],
            [
                'name' => 'RM Salero Basamo Jati',
                'business_type' => 'restaurant',
                'status' => Tenant::STATUS_ACTIVE,
                'timezone' => 'Asia/Jakarta',
                'currency' => 'IDR',
            ],
        );

        // BusinessSetting memakai scope tenant, sehingga konteks harus aktif
        // sebelum relasi firstOrCreate dijalankan.
        app(TenantContext::class)->set($tenant);

        $tenant->businessSetting()->firstOrCreate([
            'business_name' => 'RM Salero Basamo Jati',
            'timezone' => 'Asia/Jakarta',
        ]);
    }
}

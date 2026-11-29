<?php

namespace Tests;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak boleh bergantung pada artefak build Vite.
        $this->withoutVite();

        // Migrasi backfill sudah membuat tenant legacy; semua fixture POS
        // dibuat di tenant ini kecuali test isolasi yang berganti konteks.
        $tenant = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
        app(TenantContext::class)->set($tenant);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();

        parent::tearDown();
    }
}

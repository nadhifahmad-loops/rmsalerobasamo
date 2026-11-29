<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LEGACY_SLUG = 'rm-salero-basamo-jati';

    private const TENANT_OWNED_TABLES = [
        'users',
        'audit_logs',
        'categories',
        'products',
        'product_variants',
        'dining_tables',
        'orders',
        'order_items',
        'payments',
        'shifts',
    ];

    /**
     * Run the migrations.
     *
     * Asumsi eksplisit: sebelum Phase 1 database berisi satu usaha lama saja.
     * Bila ternyata ada beberapa usaha, baris lama harus dipetakan ke tenant
     * masing-masing sebelum migration ini dijalankan.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $tenantId = DB::table('tenants')->where('slug', self::LEGACY_SLUG)->value('id');

            if ($tenantId === null) {
                $tenantId = DB::table('tenants')->insertGetId([
                    'name' => 'RM Salero Basamo Jati',
                    'slug' => self::LEGACY_SLUG,
                    'business_type' => 'restaurant',
                    'status' => 'active',
                    'timezone' => 'Asia/Jakarta',
                    'currency' => 'IDR',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('business_settings')->updateOrInsert(
                ['tenant_id' => $tenantId],
                [
                    'business_name' => 'RM Salero Basamo Jati',
                    'timezone' => 'Asia/Jakarta',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            foreach (self::TENANT_OWNED_TABLES as $tableName) {
                DB::table($tableName)
                    ->whereNull('tenant_id')
                    ->update(['tenant_id' => $tenantId]);
            }

            $ownerId = DB::table('users')->where('username', 'owner')->value('id');

            if ($ownerId !== null) {
                DB::table('tenants')->where('id', $tenantId)->update(['owner_user_id' => $ownerId]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (array_reverse(self::TENANT_OWNED_TABLES) as $tableName) {
                DB::table($tableName)->update(['tenant_id' => null]);
            }

            DB::table('business_settings')
                ->whereIn('tenant_id', function ($query): void {
                    $query->select('id')->from('tenants')->where('slug', self::LEGACY_SLUG);
                })
                ->delete();

            DB::table('tenants')->where('slug', self::LEGACY_SLUG)->delete();
        });
    }
};

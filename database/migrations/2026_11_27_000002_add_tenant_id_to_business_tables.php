<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel yang dimiliki tenant. users dan audit_logs nullable karena akun
     * platform serta aksi platform tidak memiliki tenant.
     *
     * restrictOnDelete dipakai agar data transaksi tidak bisa kehilangan tenant
     * induknya akibat penghapusan tidak sengaja.
     *
     * @var list<string>
     */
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
     */
    public function up(): void
    {
        foreach (self::TENANT_OWNED_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('tenant_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('tenants')
                    ->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse(self::TENANT_OWNED_TABLES) as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropForeign(['tenant_id']);
                $table->dropColumn('tenant_id');
            });
        }
    }
};

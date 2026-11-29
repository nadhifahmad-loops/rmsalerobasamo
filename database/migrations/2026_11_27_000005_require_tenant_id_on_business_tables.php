<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * users dan audit_logs sengaja tetap nullable untuk akun/aksi platform.
     *
     * @var list<string>
     */
    private const REQUIRED_TABLES = [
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
        foreach (self::REQUIRED_TABLES as $tableName) {
            $this->changeTenantNullability($tableName, false);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse(self::REQUIRED_TABLES) as $tableName) {
            $this->changeTenantNullability($tableName, true);
        }
    }

    /**
     * FK dilepas sebelum change() karena MySQL menolak mengubah kolom yang
     * masih menjadi foreign key. Constraint dipasang kembali setelah kolom
     * final supaya integrity tidak bergantung pada urutan migration.
     */
    private function changeTenantNullability(string $tableName, bool $nullable): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($nullable): void {
            $table->dropForeign(['tenant_id']);
            $table->unsignedBigInteger('tenant_id')->nullable($nullable)->change();
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();
        });
    }
};

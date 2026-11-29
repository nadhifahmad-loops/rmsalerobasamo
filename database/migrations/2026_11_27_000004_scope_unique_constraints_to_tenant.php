<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->replaceUnique('categories', ['name'], ['tenant_id', 'name']);
        $this->replaceUnique('dining_tables', ['table_number'], ['tenant_id', 'table_number']);
        $this->replaceUnique('orders', ['order_number'], ['tenant_id', 'order_number']);

        // MySQL menolak drop index unique yang masih dipakai FK (error 1553).
        // FK order_id dan tenant_id dilepas, index diskop per tenant, index
        // biasa disiapkan untuk FK order_id, lalu kedua FK dipasang kembali.
        // UUID order bersifat global sehingga unique (tenant_id, order_id)
        // tetap menjamin satu payment per order.
        $this->dropForeignIfExists('payments', 'order_id');
        $this->dropForeignIfExists('payments', 'tenant_id');
        $this->dropUniqueIfExists('payments', ['order_id']);
        $this->addUniqueIfMissing('payments', ['tenant_id', 'order_id']);
        $this->addIndexIfMissing('payments', ['order_id']);
        $this->addForeignIfMissing('payments', 'order_id', 'orders');
        $this->addForeignIfMissing('payments', 'tenant_id', 'tenants');

        $this->replaceUnique('payments', ['payment_number'], ['tenant_id', 'payment_number']);
        // BUSINESS-RULES §6.10: idempotency_key sengaja tetap unique global
        // dari migration payments awal, tidak diskop per tenant.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Composite unique yang dibuat up() dipakai MySQL sebagai index
        // pendukung FK tenant_id. Semua FK terkait dilepas lebih dulu agar
        // drop index tidak menemukan error 1553.
        $tenantTables = ['payments', 'orders', 'dining_tables', 'categories'];

        $this->dropForeignIfExists('payments', 'order_id');

        foreach ($tenantTables as $tableName) {
            $this->dropForeignIfExists($tableName, 'tenant_id');
        }

        $this->replaceUnique('payments', ['tenant_id', 'payment_number'], ['payment_number']);
        $this->dropIndexIfExists('payments', ['order_id']);
        $this->replaceUnique('payments', ['tenant_id', 'order_id'], ['order_id']);
        $this->replaceUnique('orders', ['tenant_id', 'order_number'], ['order_number']);
        $this->replaceUnique('dining_tables', ['tenant_id', 'table_number'], ['table_number']);
        $this->replaceUnique('categories', ['tenant_id', 'name'], ['name']);

        $this->addForeignIfMissing('payments', 'order_id', 'orders');

        foreach ($tenantTables as $tableName) {
            $this->addForeignIfMissing($tableName, 'tenant_id', 'tenants');
        }
    }

    /**
     * @param  list<string>  $from
     * @param  list<string>  $to
     */
    private function replaceUnique(string $tableName, array $from, array $to): void
    {
        $this->dropUniqueIfExists($tableName, $from);
        $this->addUniqueIfMissing($tableName, $to);
    }

    /**
     * @param  list<string>  $columns
     */
    private function dropUniqueIfExists(string $tableName, array $columns): void
    {
        if (! Schema::hasIndex($tableName, $this->indexName($tableName, $columns, 'unique'), 'unique')) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($columns): void {
            $table->dropUnique($columns);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function addUniqueIfMissing(string $tableName, array $columns): void
    {
        if (Schema::hasIndex($tableName, $this->indexName($tableName, $columns, 'unique'), 'unique')) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($columns): void {
            $table->unique($columns);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function dropIndexIfExists(string $tableName, array $columns): void
    {
        // SQLite melaporkan type index sebagai null, jadi jangan filter berdasarkan
        // type; nama index sudah cukup unik untuk migration ini.
        if (! Schema::hasIndex($tableName, $this->indexName($tableName, $columns, 'index'))) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($columns): void {
            $table->dropIndex($columns);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function addIndexIfMissing(string $tableName, array $columns): void
    {
        // Sama seperti dropIndexIfExists: SQLite tidak mengisi type index.
        if (Schema::hasIndex($tableName, $this->indexName($tableName, $columns, 'index'))) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($columns): void {
            $table->index($columns);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function indexName(string $tableName, array $columns, string $suffix): string
    {
        return $tableName.'_'.implode('_', $columns).'_'.$suffix;
    }

    private function hasForeignKey(string $tableName, string $column): bool
    {
        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if ($foreignKey['columns'] === [$column]) {
                return true;
            }
        }

        return false;
    }

    private function dropForeignIfExists(string $tableName, string $column): void
    {
        if (! $this->hasForeignKey($tableName, $column)) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($column): void {
            $table->dropForeign([$column]);
        });
    }

    private function addForeignIfMissing(string $tableName, string $column, string $referenceTable): void
    {
        if ($this->hasForeignKey($tableName, $column)) {
            return;
        }

        Schema::table($tableName, static function (Blueprint $table) use ($column, $referenceTable): void {
            $table->foreign($column)->references('id')->on($referenceTable)->restrictOnDelete();
        });
    }
};

<?php

use Illuminate\Support\Facades\Schema;

it('dapat memutar ulang migrasi scope unique constraints tanpa duplikat index', function () {
    $migration = require database_path('migrations/2026_11_27_000004_scope_unique_constraints_to_tenant.php');

    expect(Schema::hasIndex('payments', 'payments_tenant_id_order_id_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('payments', 'payments_order_id_index'))->toBeTrue()
        ->and(Schema::hasIndex('orders', 'orders_tenant_id_order_number_unique', 'unique'))->toBeTrue();

    $migration->down();

    expect(Schema::hasIndex('payments', 'payments_order_id_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('payments', 'payments_tenant_id_order_id_unique', 'unique'))->toBeFalse()
        ->and(Schema::hasIndex('payments', 'payments_order_id_index'))->toBeFalse()
        ->and(Schema::hasIndex('orders', 'orders_order_number_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('orders', 'orders_tenant_id_order_number_unique', 'unique'))->toBeFalse();

    $migration->up();

    expect(Schema::hasIndex('payments', 'payments_tenant_id_order_id_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('payments', 'payments_idempotency_key_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('payments', 'payments_order_id_index'))->toBeTrue()
        ->and(Schema::hasIndex('payments', 'payments_order_id_unique', 'unique'))->toBeFalse()
        ->and(Schema::hasIndex('orders', 'orders_tenant_id_order_number_unique', 'unique'))->toBeTrue();

    $paymentForeignKeys = collect(Schema::getForeignKeys('payments'))
        ->pluck('columns')
        ->all();

    expect($paymentForeignKeys)->toContain(['order_id'])
        ->and($paymentForeignKeys)->toContain(['tenant_id']);
});

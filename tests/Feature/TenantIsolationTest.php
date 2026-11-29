<?php

use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Tests\Concerns\WithTenantContext;

uses(WithTenantContext::class);

it('mengisolasi query dan penulisan model milik tenant', function () {
    $legacy = $this->legacyTenant();
    $other = Tenant::factory()->create();
    $legacyCategory = Category::factory()->create(['name' => 'Bumbu Legend']);

    $this->withTenant($other, function () use ($legacy, $legacyCategory, $other): void {
        expect(Category::query()->find($legacyCategory->id))->toBeNull();
        expect(fn () => Category::query()->findOrFail($legacyCategory->id))
            ->toThrow(ModelNotFoundException::class);

        // tenant_id tidak boleh masuk lewat mass assignment; guard tetap
        // menguji percobaan lintas tenant lewat forceFill.
        $massAssigned = Category::create([
            'tenant_id' => $legacy->id,
            'name' => 'Bumbu Legend',
        ]);
        expect($massAssigned->tenant_id)->toBe($other->id);

        $forced = new Category(['name' => 'Tulisan lintas tenant']);
        $forced->forceFill(['tenant_id' => $legacy->id]);

        expect(fn () => $forced->save())->toThrow(RuntimeException::class);
    });
});

it('menolak akses order dan meja tenant lain', function () {
    $admin = User::factory()->admin()->create();
    $other = Tenant::factory()->create();

    $foreign = $this->withTenant($other, function (): array {
        $otherAdmin = User::factory()->admin()->create();
        $table = DiningTable::factory()->create(['table_number' => '99']);
        $order = Order::factory()->create([
            'dining_table_id' => $table->id,
            'table_label_snapshot' => 'Meja 99',
            'cashier_id' => $otherAdmin->id,
        ]);

        return ['admin' => $otherAdmin, 'table' => $table, 'order' => $order];
    });

    $this->actingAs($admin)
        ->get(route('orders.show', $foreign['order']))
        ->assertNotFound();

    $this->actingAs($admin)
        ->post(route('orders.store'), ['dining_table_id' => $foreign['table']->id])
        ->assertSessionHasErrors('dining_table_id');

    $this->actingAs($admin)
        ->get(route('orders.index', ['cashier_id' => $foreign['admin']->id]))
        ->assertSessionHasErrors('cashier_id');
});

it('menolak produk dan variasi tenant lain saat menambah item', function () {
    $admin = User::factory()->admin()->create();
    $localOrder = Order::factory()->create(['cashier_id' => $admin->id]);
    $other = Tenant::factory()->create();

    $foreign = $this->withTenant($other, function (): array {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

        return ['product' => $product, 'variant' => $variant];
    });

    $this->actingAs($admin)
        ->post(route('orders.items.store', $localOrder), [
            'product_id' => $foreign['product']->id,
            'product_variant_id' => $foreign['variant']->id,
            'quantity' => 1,
        ])
        ->assertSessionHasErrors(['product_id', 'product_variant_id']);
});

it('laporan tidak menghitung transaksi tenant lain', function () {
    $admin = User::factory()->admin()->create();
    $paidAt = now('Asia/Jakarta');

    $localOrder = Order::factory()->paid()->create([
        'cashier_id' => $admin->id,
        'paid_at' => $paidAt,
        'total' => 50_000,
    ]);
    Payment::factory()->create([
        'order_id' => $localOrder->id,
        'amount' => 50_000,
        'processed_by' => $admin->id,
    ]);

    $other = Tenant::factory()->create();
    $this->withTenant($other, function () use ($paidAt): void {
        $otherUser = User::factory()->create();
        $foreignOrder = Order::factory()->paid()->create([
            'cashier_id' => $otherUser->id,
            'paid_at' => $paidAt,
            'total' => 90_000,
        ]);
        Payment::factory()->create([
            'order_id' => $foreignOrder->id,
            'amount' => 90_000,
            'processed_by' => $otherUser->id,
        ]);
    });

    $this->actingAs($admin)
        ->get(route('reports.index'))
        ->assertInertia(fn ($page) => $page
            ->component('reports/index')
            ->where('report.summary.revenue', 50_000)
            ->where('report.summary.transactions', 1));
});

it('menolak tenant nonaktif dan akun platform dari area POS', function () {
    $suspended = Tenant::factory()->suspended()->create();
    $suspendedUser = $this->withTenant($suspended, fn () => User::factory()->create());

    $this->actingAs($suspendedUser)
        ->get(route('dashboard'))
        ->assertForbidden();

    $platformUser = User::factory()->platform()->create();

    $this->actingAs($platformUser)
        ->get(route('dashboard'))
        ->assertForbidden();
});

it('mengisolasi pengaturan usaha antar tenant', function () {
    $legacySetting = BusinessSetting::query()->firstOrFail();
    $other = Tenant::factory()->create();

    $foreign = $this->withTenant($other, function () use ($other): BusinessSetting {
        $setting = BusinessSetting::create([
            'business_name' => 'Usaha Lain',
            'timezone' => 'Asia/Jakarta',
        ]);

        expect($setting->tenant_id)->toBe($other->id);

        return $setting;
    });

    expect(BusinessSetting::query()->find($foreign->id))->toBeNull()
        ->and(BusinessSetting::query()->find($legacySetting->id)?->business_name)
        ->toBe('RM Salero Basamo Jati');

    $foreign->forceFill(['tenant_id' => $this->legacyTenant()->id]);

    expect(fn () => $foreign->save())->toThrow(RuntimeException::class);
});

it('menolak pemindahan baris ke tenant lain lewat update', function () {
    $other = Tenant::factory()->create();
    $category = Category::factory()->create(['name' => 'Menu Lokal']);

    $category->forceFill([
        'tenant_id' => $other->id,
        'name' => 'Menu Dipindah',
    ]);

    expect(fn () => $category->save())->toThrow(RuntimeException::class);
    expect($category->fresh()?->name)->toBe('Menu Lokal');
});

it('laporan tidak menjumlahkan payment tenant lain yang menaut ke order lokal', function () {
    $admin = User::factory()->admin()->create();
    $paidAt = now('Asia/Jakarta');

    $order = Order::factory()->paid()->create([
        'cashier_id' => $admin->id,
        'paid_at' => $paidAt,
        'total' => 50_000,
    ]);
    Payment::factory()->create([
        'order_id' => $order->id,
        'amount' => 50_000,
        'processed_by' => $admin->id,
    ]);

    $other = Tenant::factory()->create();
    $this->withTenant($other, function () use ($order): void {
        $otherUser = User::factory()->create();

        Payment::factory()->create([
            'order_id' => $order->id,
            'payment_number' => 'PAY-FOREIGN-JOIN',
            'idempotency_key' => 'foreign-join-'.Str::random(12),
            'amount' => 999_999,
            'processed_by' => $otherUser->id,
        ]);
    });

    $this->actingAs($admin)
        ->get(route('reports.index'))
        ->assertInertia(fn ($page) => $page
            ->component('reports/index')
            ->where('report.summary.revenue', 50_000)
            ->where('report.summary.transactions', 1));
});

it('tenant suspended tetap dapat mengelola akun sendiri', function () {
    $suspended = Tenant::factory()->suspended()->create();
    $user = $this->withTenant($suspended, fn () => User::factory()->create());

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertForbidden();
});

it('menolak kasir tenant lain saat membuka shift', function () {
    $other = Tenant::factory()->create();
    $foreignUser = $this->withTenant($other, fn () => User::factory()->create());

    expect(fn () => app(ShiftService::class)->open($foreignUser->id, 100_000))
        ->toThrow(ModelNotFoundException::class);
});

<?php

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WithTenantContext;

uses(WithTenantContext::class);

/**
 * @return array{subscription: Subscription, invoice: SubscriptionInvoice, payment: SubscriptionPayment}
 */
function platformBillingDataForTest(
    Tenant $tenant,
    SubscriptionPlan $plan,
    string $subscriptionStatus,
    string $invoiceStatus,
    string $paymentStatus,
): array {
    $context = app(TenantContext::class);
    $previous = $context->tenant();
    $context->set($tenant);

    try {
        $start = now()->subDay();
        $subscription = Subscription::query()->create([
            'plan_id' => $plan->id,
            'status' => $subscriptionStatus,
            'trial_ends_at' => $start,
            'current_period_start' => $start,
            'current_period_end' => $start->copy()->addMonth(),
        ]);
        $invoice = SubscriptionInvoice::query()->create([
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
            'invoice_number' => 'INV-PLATFORM-'.strtoupper(Str::random(10)),
            'plan_name' => $plan->name,
            'amount' => $plan->price,
            'period_start' => $start,
            'period_end' => $start->copy()->addMonth(),
            'due_at' => $start,
            'status' => $invoiceStatus,
        ]);
        $payment = SubscriptionPayment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-PLATFORM-'.strtoupper(Str::random(10)),
            'amount' => $invoice->amount,
            'proof_path' => 'subscription-proofs/test.jpg',
            'status' => $paymentStatus,
            'submitted_at' => now(),
            'verified_at' => $paymentStatus === SubscriptionPayment::STATUS_PAID ? now() : null,
        ]);

        return ['subscription' => $subscription, 'invoice' => $invoice, 'payment' => $payment];
    } finally {
        $context->set($previous);
    }
}

function platformAdminAccountForTest(): User
{
    $user = User::factory()->platform()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->id,
        'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
    ]);

    return $user;
}

it('mengunci area platform hanya untuk akun yang terdaftar sebagai super admin', function () {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->get(route('platform.dashboard'))
        ->assertForbidden();

    $this->actingAs($owner)
        ->post(route('platform.plans.store'), [])
        ->assertForbidden();

    $admin = User::factory()->platform()->create();
    app(TenantContext::class)->clear();

    $this->actingAs($admin)
        ->get(route('platform.dashboard'))
        ->assertForbidden();

    PlatformAdmin::query()->create([
        'user_id' => $admin->id,
        'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
    ]);

    $this->actingAs($admin)
        ->get(route('platform.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('platform/dashboard'));
});

it('menghitung MRR hanya dari subscription active dan pendapatan hanya dari payment paid', function () {
    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $activePlan = SubscriptionPlan::query()->create([
        'name' => 'Paket Aktif',
        'code' => 'paket-aktif',
        'price' => 100_000,
    ]);
    $trialPlan = SubscriptionPlan::query()->create([
        'name' => 'Paket Trial',
        'code' => 'paket-trial',
        'price' => 250_000,
    ]);

    platformBillingDataForTest($legacy, $activePlan, Subscription::STATUS_ACTIVE, SubscriptionInvoice::STATUS_PAID, SubscriptionPayment::STATUS_PAID);

    $other = Tenant::factory()->create();
    platformBillingDataForTest($other, $trialPlan, Subscription::STATUS_TRIALING, SubscriptionInvoice::STATUS_AWAITING_PAYMENT, SubscriptionPayment::STATUS_PENDING);

    $admin = platformAdminAccountForTest();
    app(TenantContext::class)->clear();

    $this->actingAs($admin)
        ->get(route('platform.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('platform/dashboard')
            ->where('metrics.mrr', 100_000)
            ->where('metrics.revenue', 100_000)
            ->where('metrics.awaiting_payment', 1)
            ->where('metrics.tenants', 2)
            ->where('status_counts.active', 2));
});

it('mencatat audit platform saat paket dibuat diperbarui dan dinonaktifkan', function () {
    $admin = platformAdminAccountForTest();
    app(TenantContext::class)->clear();

    $this->actingAs($admin)
        ->post(route('platform.plans.store'), [
            'name' => 'Paket Baru',
            'code' => 'paket-baru',
            'description' => 'Paket uji platform',
            'price' => 125_000,
            'interval_months' => 1,
            'sort_order' => 1,
            'is_active' => true,
        ])
        ->assertRedirect(route('platform.plans.index'));

    $plan = SubscriptionPlan::query()->where('code', 'paket-baru')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('platform.plans.update', $plan), [
            'name' => 'Paket Baru Edit',
            'code' => 'paket-baru',
            'description' => 'Paket uji platform',
            'price' => 150_000,
            'interval_months' => 2,
            'sort_order' => 1,
            'is_active' => true,
        ])
        ->assertRedirect(route('platform.plans.index'));

    $this->actingAs($admin)
        ->post(route('platform.plans.toggle', $plan))
        ->assertRedirect(route('platform.plans.index'));

    expect($plan->fresh()->name)->toBe('Paket Baru Edit')
        ->and($plan->fresh()->price)->toBe(150_000)
        ->and($plan->fresh()->is_active)->toBeFalse();

    foreach (['platform.plan_created', 'platform.plan_updated', 'platform.plan_toggled'] as $action) {
        expect(DB::table('audit_logs')
            ->where('action', $action)
            ->whereNull('tenant_id')
            ->where('user_id', $admin->id)
            ->exists())->toBeTrue();
    }
});

it('hanya super admin yang dapat mengubah masa tenggang tagihan', function () {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->put(route('platform.billing-settings.update'), ['grace_days' => 7])
        ->assertForbidden();

    $admin = platformAdminAccountForTest();
    app(TenantContext::class)->clear();

    $this->actingAs($admin)
        ->put(route('platform.billing-settings.update'), ['grace_days' => 0])
        ->assertSessionHasErrors('grace_days');

    $this->actingAs($admin)
        ->put(route('platform.billing-settings.update'), ['grace_days' => 7])
        ->assertRedirect();

    $this->actingAs($admin)
        ->get(route('platform.billing-settings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('platform/billing-settings')
            ->where('settings.grace_days', 7)
            ->where('gateway.name', 'xendit'));

    expect(DB::table('platform_settings')
        ->where('key', PlatformSetting::KEY_GRACE_DAYS)
        ->value('value'))->toBe('7');
});

it('hanya super admin yang dapat mengubah status tenant dan audit tetap tanpa tenant', function () {
    $owner = User::factory()->owner()->create();
    $tenant = Tenant::factory()->create();

    $this->actingAs($owner)
        ->patch(route('platform.tenants.status', $tenant), ['status' => Tenant::STATUS_SUSPENDED])
        ->assertForbidden();

    $admin = platformAdminAccountForTest();
    app(TenantContext::class)->clear();

    $this->actingAs($admin)
        ->patch(route('platform.tenants.status', $tenant), ['status' => Tenant::STATUS_SUSPENDED])
        ->assertRedirect(route('platform.tenants.show', $tenant));

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_SUSPENDED)
        ->and(DB::table('audit_logs')
            ->where('action', 'platform.tenant_status_updated')
            ->whereNull('tenant_id')
            ->where('user_id', $admin->id)
            ->exists())->toBeTrue();
});

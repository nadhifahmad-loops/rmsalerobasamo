<?php

use App\Models\BusinessSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RegistrationService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

it('membuat tenant owner dan trial satu bulan secara atomik saat registrasi', function () {
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
        'interval_months' => 1,
    ]);

    $this->post(route('register'), [
        'business_name' => 'Kedai Baru',
        'business_type' => 'rumah makan',
        'owner_name' => 'Pemilik Baru',
        'username' => 'pemilikbaru',
        'email' => 'pemilikbaru@example.com',
        'phone' => '081234567890',
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'plan_id' => $plan->id,
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();

    $tenant = Tenant::query()->where('slug', 'kedai-baru')->firstOrFail();
    $owner = User::query()->where('username', 'pemilikbaru')->firstOrFail();
    $subscription = Subscription::withoutGlobalScope('tenant')
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();
    $setting = BusinessSetting::withoutGlobalScope('tenant')
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    expect($tenant->status)->toBe(Tenant::STATUS_ACTIVE)
        ->and($tenant->owner_user_id)->toBe($owner->id)
        ->and($owner->tenant_id)->toBe($tenant->id)
        ->and($owner->role->name)->toBe('owner')
        ->and($owner->password)->not->toBe('PasswordBaru123!')
        ->and(Hash::check('PasswordBaru123!', $owner->password))->toBeTrue()
        ->and($setting->business_name)->toBe('Kedai Baru')
        ->and($subscription->status)->toBe(Subscription::STATUS_TRIALING)
        ->and($subscription->grandfathered)->toBeFalse()
        ->and($subscription->trial_ends_at->toDateString())->toBe('2026-12-28')
        ->and($subscription->plan_id)->toBe($plan->id);

    expect(DB::table('audit_logs')
        ->where('action', 'tenant.registered')
        ->where('tenant_id', $tenant->id)
        ->exists())->toBeTrue();
});

it('menolak username dan email yang dipakai tenant lain tanpa menyisakan tenant', function () {
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);

    $existing = User::factory()->create([
        'username' => 'sudahdipakai',
        'email' => 'sudahdipakai@example.com',
    ]);

    $base = [
        'business_name' => 'Usaha Duplikat',
        'owner_name' => 'Pemilik Duplikat',
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'plan_id' => $plan->id,
    ];

    $this->post(route('register'), $base + [
        'username' => $existing->username,
        'email' => 'emailbaru@example.com',
    ])->assertSessionHasErrors('username');

    $this->post(route('register'), $base + [
        'username' => 'usernamebaru',
        'email' => $existing->email,
    ])->assertSessionHasErrors('email');

    expect(Tenant::query()->where('slug', 'usaha-duplikat')->exists())->toBeFalse()
        ->and(User::query()->where('username', 'usernamebaru')->exists())->toBeFalse()
        ->and(Subscription::withoutGlobalScope('tenant')->count())->toBe(0);
});

it('menggulung seluruh registrasi bila pembuatan owner gagal', function () {
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);

    User::factory()->create([
        'username' => 'emailterpakai',
        'email' => 'terpakai@example.com',
    ]);

    $contextBefore = app(TenantContext::class)->id();

    expect(fn () => app(RegistrationService::class)->register([
        'business_name' => 'Usaha Gagal',
        'business_type' => null,
        'owner_name' => 'Pemilik Gagal',
        'username' => 'pemilikgagal',
        'email' => 'terpakai@example.com',
        'phone' => null,
        'password' => 'PasswordBaru123!',
    ], $plan))->toThrow(QueryException::class);

    expect(Tenant::query()->where('slug', 'usaha-gagal')->exists())->toBeFalse()
        ->and(BusinessSetting::withoutGlobalScope('tenant')->where('business_name', 'Usaha Gagal')->exists())->toBeFalse()
        ->and(Subscription::withoutGlobalScope('tenant')->count())->toBe(0)
        ->and(app(TenantContext::class)->id())->toBe($contextBefore);
});

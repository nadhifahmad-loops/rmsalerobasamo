<?php

use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionBillingService;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithTenantContext;

uses(WithTenantContext::class);

/** PNG 1x1 dari konten agar test tidak bergantung pada ekstensi GD. */
function proofUploadForTest(string $name = 'bukti.png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true),
    );
}

/**
 * @return array{user: User, subscription: Subscription, invoice: SubscriptionInvoice}
 */
function billingFixtureForTest(
    Tenant $tenant,
    SubscriptionPlan $plan,
    string $invoiceStatus = SubscriptionInvoice::STATUS_UNPAID,
    ?CarbonInterface $periodStart = null,
): array {
    $context = app(TenantContext::class);
    $previous = $context->tenant();
    $context->set($tenant);

    try {
        $start = $periodStart ?? now()->subDay();
        $user = User::factory()->owner()->create();
        $subscription = Subscription::query()->create([
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_TRIAL,
            'trial_ends_at' => $start,
        ]);
        $invoice = SubscriptionInvoice::query()->create([
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
            'invoice_number' => 'INV-TEST-'.strtoupper(Str::random(10)),
            'plan_name' => $plan->name,
            'amount' => $plan->price,
            'period_start' => $start,
            'period_end' => $start->copy()->addMonth(),
            'due_at' => $start,
            'status' => $invoiceStatus,
        ]);

        return ['user' => $user, 'subscription' => $subscription, 'invoice' => $invoice];
    } finally {
        $context->set($previous);
    }
}

function platformAdminForTest(): User
{
    // Buat akun sebelum konteks tenant dihapus: UserFactory memerlukan tenant,
    // lalu state platform() menimpa tenant_id menjadi null.
    $user = User::factory()->platform()->create();

    PlatformAdmin::query()->create([
        'user_id' => $user->id,
        'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
    ]);

    return $user;
}

it('mengisolasi tagihan antar tenant dan menolak bukti lintas tenant', function () {
    Storage::fake('public');

    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);

    $local = billingFixtureForTest($legacy, $plan);
    $other = Tenant::factory()->create();
    $foreign = billingFixtureForTest($other, $plan);

    $this->actingAs($foreign['user'])
        ->get(route('subscription.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('subscription/index')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $foreign['invoice']->id));

    $this->actingAs($foreign['user'])
        ->post(route('subscription.proof.store', $local['invoice']->id), [
            'proof' => proofUploadForTest(),
        ])
        ->assertNotFound();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->count())->toBe(0);
});

it('menolak upload bukti untuk kasir dan memakai nominal dari database untuk owner', function () {
    Storage::fake('public');

    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 175_000,
    ]);
    $fixture = billingFixtureForTest($legacy, $plan);
    $kasir = User::factory()->create();

    $this->actingAs($kasir)
        ->post(route('subscription.proof.store', $fixture['invoice']->id), [
            'proof' => proofUploadForTest(),
        ])
        ->assertForbidden();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->count())->toBe(0);

    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->post(route('subscription.proof.store', $fixture['invoice']->id), [
            'proof' => proofUploadForTest(),
            'amount' => 1,
        ])
        ->assertRedirect(route('subscription.index'));

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    expect($payment->amount)->toBe(175_000)
        ->and($payment->status)->toBe(SubscriptionPayment::STATUS_PENDING)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_PENDING_VERIFICATION);
});

it('mengizinkan tenant suspended membayar tetapi tetap menolak area POS', function () {
    Storage::fake('public');

    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);
    $suspended = Tenant::factory()->suspended()->create();
    $fixture = billingFixtureForTest($suspended, $plan);

    $this->actingAs($fixture['user'])
        ->get(route('dashboard'))
        ->assertForbidden();

    $this->actingAs($fixture['user'])
        ->post(route('subscription.proof.store', $fixture['invoice']->id), [
            'proof' => proofUploadForTest(),
        ])
        ->assertRedirect(route('subscription.index'));

    expect(SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->count())->toBe(1);
});

it('mencegah approval ganda dan memakai periode invoice tanpa periode baru', function () {
    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 200_000,
    ]);
    $trialEnd = now()->addDays(3);
    $fixture = billingFixtureForTest(
        $legacy,
        $plan,
        SubscriptionInvoice::STATUS_PENDING_VERIFICATION,
        $trialEnd,
    );
    $payment = SubscriptionPayment::query()->create([
        'invoice_id' => $fixture['invoice']->id,
        'payment_number' => 'PAY-TEST-'.Str::random(8),
        'amount' => $fixture['invoice']->amount,
        'proof_path' => 'subscription-proofs/test.jpg',
        'status' => SubscriptionPayment::STATUS_PENDING,
        'submitted_at' => now(),
    ]);

    $admin = platformAdminForTest();
    app(TenantContext::class)->clear();
    $this->actingAs($admin);

    $service = app(SubscriptionBillingService::class);
    $service->approvePayment($fixture['invoice']);

    $paid = SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id);
    $subscription = Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id);
    $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id);

    expect($paid->status)->toBe(SubscriptionPayment::STATUS_PAID)
        ->and($paid->verified_by)->toBe($admin->id)
        ->and($subscription->status)->toBe(Subscription::STATUS_ACTIVE)
        ->and($subscription->current_period_start->toDateString())->toBe($trialEnd->toDateString())
        ->and($subscription->current_period_end->toDateString())->toBe($trialEnd->copy()->addMonth()->toDateString())
        ->and($invoice->status)->toBe(SubscriptionInvoice::STATUS_PAID);

    expect(DB::table('audit_logs')
        ->where('action', 'platform.subscription_payment_approved')
        ->whereNull('tenant_id')
        ->where('user_id', $admin->id)
        ->exists())->toBeTrue();

    expect(fn () => $service->approvePayment($fixture['invoice']))
        ->toThrow(ValidationException::class);
});

it('mengizinkan bukti dikirim ulang setelah pembayaran ditolak', function () {
    Storage::fake('public');

    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);
    $fixture = billingFixtureForTest($legacy, $plan);
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->post(route('subscription.proof.store', $fixture['invoice']->id), [
            'proof' => proofUploadForTest('bukti-pertama.png'),
        ])
        ->assertRedirect(route('subscription.index'));

    $first = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    $admin = platformAdminForTest();
    app(TenantContext::class)->clear();
    $this->actingAs($admin);
    app(SubscriptionBillingService::class)->rejectPayment($fixture['invoice'], 'Bukti tidak terbaca.');

    $rejected = SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($first->id);
    $rejectedInvoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id);

    expect($rejected->status)->toBe(SubscriptionPayment::STATUS_REJECTED)
        ->and($rejected->rejection_reason)->toBe('Bukti tidak terbaca.')
        ->and($rejectedInvoice->status)->toBe(SubscriptionInvoice::STATUS_REJECTED)
        ->and($rejectedInvoice->rejection_note)->toBe('Bukti tidak terbaca.');

    $this->actingAs($owner)
        ->post(route('subscription.proof.store', $fixture['invoice']->id), [
            'proof' => proofUploadForTest('bukti-kedua.png'),
        ])
        ->assertRedirect(route('subscription.index'));

    $pending = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->where('status', SubscriptionPayment::STATUS_PENDING)
        ->firstOrFail();
    $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id);

    expect($pending->id)->not->toBe($first->id)
        ->and($invoice->status)->toBe(SubscriptionInvoice::STATUS_PENDING_VERIFICATION)
        ->and($invoice->rejection_note)->toBeNull();
});

it('membuat satu invoice per periode walaupun scheduler dijalankan dua kali', function () {
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
        'interval_months' => 1,
    ]);
    $subscription = Subscription::query()->create([
        'plan_id' => $plan->id,
        'status' => Subscription::STATUS_TRIAL,
        'trial_ends_at' => now()->subDay(),
    ]);

    Artisan::call('subscriptions:generate-invoices');
    expect(Artisan::output())->toContain('Invoice dibuat: 1');

    Artisan::call('subscriptions:generate-invoices');
    expect(Artisan::output())->toContain('Invoice dibuat: 0');

    $invoice = SubscriptionInvoice::query()->where('subscription_id', $subscription->id)->firstOrFail();

    expect(SubscriptionInvoice::query()->where('subscription_id', $subscription->id)->count())->toBe(1)
        ->and($invoice->amount)->toBe(150_000)
        ->and($invoice->plan_name)->toBe('Paket Reguler')
        ->and(Subscription::query()->findOrFail($subscription->id)->status)->toBe(Subscription::STATUS_PAST_DUE);
});

it('tidak menagih langganan grandfathered', function () {
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);
    $subscription = Subscription::query()->create([
        'plan_id' => $plan->id,
        'status' => Subscription::STATUS_TRIAL,
        'trial_ends_at' => now()->subDay(),
        'grandfathered' => true,
    ]);

    Artisan::call('subscriptions:generate-invoices');

    expect(Artisan::output())->toContain('Invoice dibuat: 0')
        ->and(SubscriptionInvoice::query()->count())->toBe(0)
        ->and(Subscription::query()->findOrFail($subscription->id)->status)->toBe(Subscription::STATUS_TRIAL);
});

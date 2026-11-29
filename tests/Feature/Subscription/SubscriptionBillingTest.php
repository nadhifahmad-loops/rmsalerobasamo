<?php

use App\Models\AuditLog;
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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithTenantContext;

uses(WithTenantContext::class);

beforeEach(function () {
    config()->set('services.midtrans.server_key', 'test-server-key');
    config()->set('services.midtrans.is_production', false);
});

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

function fakeMidtransChargeForTest(string $redirectUrl = 'https://sandbox.midtrans.com/pay/mock'): void
{
    Http::fake([
        '*/v1/transactions' => Http::response([
            'token' => 'mock-token',
            'redirect_url' => $redirectUrl,
        ], 201),
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function midtransPayloadForTest(
    string $orderId,
    int $amount,
    string $transactionStatus = 'settlement',
    array $overrides = [],
    bool $validSignature = true,
): array {
    $payload = array_merge([
        'order_id' => $orderId,
        'status_code' => '00',
        'gross_amount' => (string) $amount,
        'transaction_status' => $transactionStatus,
        'transaction_id' => 'midtrans-'.Str::lower(Str::random(10)),
        'status_message' => 'Transaksi berhasil.',
        'fraud_status' => 'accept',
        'signature_key' => '',
    ], $overrides);

    $payload['signature_key'] = $validSignature
        ? hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key')
        : 'tanda-tangan-palsu';

    return $payload;
}

function notifyMidtransForTest(array $payload)
{
    return test()->postJson(route('billing.midtrans.notify'), $payload);
}

it('mengisolasi tagihan antar tenant dan menolak pembayaran lintas tenant', function () {
    fakeMidtransChargeForTest();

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
        ->post(route('subscription.invoices.pay', $local['invoice']->id))
        ->assertNotFound();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->count())->toBe(0);
});

it('menolak pembayaran untuk kasir dan memakai nominal dari database untuk owner', function () {
    fakeMidtransChargeForTest();

    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 175_000,
    ]);
    $fixture = billingFixtureForTest($legacy, $plan);
    $kasir = User::factory()->create();

    $this->actingAs($kasir)
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertForbidden();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->count())->toBe(0);

    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id), [
            'amount' => 1,
            'gross_amount' => 1,
        ])
        ->assertRedirect('https://sandbox.midtrans.com/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    Http::assertSent(fn ($request) => data_get($request->data(), 'transaction_details.gross_amount') === 175_000);

    expect($payment->amount)->toBe(175_000)
        ->and($payment->gateway)->toBe(SubscriptionPayment::GATEWAY_MIDTRANS)
        ->and($payment->gateway_order_id)->toStartWith($fixture['invoice']->invoice_number)
        ->and($payment->status)->toBe(SubscriptionPayment::STATUS_PENDING)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_PENDING_VERIFICATION);
});

it('mengizinkan tenant suspended membayar tetapi tetap menolak area POS', function () {
    fakeMidtransChargeForTest();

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
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.midtrans.com/pay/mock');

    expect(SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->count())->toBe(1);
});

it('mengaktifkan langganan dari webhook settlement dan menolak replay', function () {
    fakeMidtransChargeForTest();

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
        SubscriptionInvoice::STATUS_UNPAID,
        $trialEnd,
    );

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.midtrans.com/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();
    $payload = midtransPayloadForTest((string) $payment->gateway_order_id, 200_000);

    notifyMidtransForTest($payload)->assertOk()->assertJson(['status' => 'ok']);

    $paid = SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id);
    $subscription = Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id);
    $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id);

    expect($paid->status)->toBe(SubscriptionPayment::STATUS_PAID)
        ->and($paid->gateway_reference)->toBe($payload['transaction_id'])
        ->and($paid->paid_at)->not->toBeNull()
        ->and($paid->verified_by)->toBeNull()
        ->and($subscription->status)->toBe(Subscription::STATUS_ACTIVE)
        ->and($subscription->current_period_start->toDateString())->toBe($trialEnd->toDateString())
        ->and($subscription->current_period_end->toDateString())->toBe($trialEnd->copy()->addMonth()->toDateString())
        ->and($invoice->status)->toBe(SubscriptionInvoice::STATUS_PAID);

    $audit = AuditLog::withoutGlobalScope('tenant')
        ->where('action', 'platform.subscription_payment_approved')
        ->whereNull('tenant_id')
        ->whereNull('user_id');

    expect($audit->count())->toBe(1);

    notifyMidtransForTest($payload)->assertOk()->assertJson(['status' => 'ok']);

    expect(SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->count())->toBe(1)
        ->and(AuditLog::withoutGlobalScope('tenant')
            ->where('action', 'platform.subscription_payment_approved')
            ->count())->toBe(1);
});

it('menolak notifikasi dengan signature salah atau nominal tidak cocok', function () {
    fakeMidtransChargeForTest();

    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);
    $fixture = billingFixtureForTest(
        Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail(),
        $plan,
    );

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.midtrans.com/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    notifyMidtransForTest(midtransPayloadForTest(
        (string) $payment->gateway_order_id,
        150_000,
        'settlement',
        [],
        false,
    ))->assertForbidden();

    notifyMidtransForTest(midtransPayloadForTest(
        (string) $payment->gateway_order_id,
        1,
    ))->assertUnprocessable();

    $unchanged = SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id);

    expect($unchanged->status)->toBe(SubscriptionPayment::STATUS_PENDING)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_PENDING_VERIFICATION)
        ->and(DB::table('audit_logs')->where('action', 'platform.subscription_payment_approved')->count())
        ->toBe(0);
});

it('menolak pembayaran expire dan mengizinkan pembayaran ulang', function () {
    Http::fake([
        '*/v1/transactions' => Http::sequence()
            ->push(['redirect_url' => 'https://sandbox.midtrans.com/pay/pertama'], 201)
            ->push(['redirect_url' => 'https://sandbox.midtrans.com/pay/kedua'], 201),
    ]);

    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);
    $fixture = billingFixtureForTest(
        Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail(),
        $plan,
    );

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.midtrans.com/pay/pertama');

    $first = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    notifyMidtransForTest(midtransPayloadForTest(
        (string) $first->gateway_order_id,
        150_000,
        'expire',
        ['status_message' => 'Transaksi kedaluwarsa.'],
    ))->assertOk();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($first->id)->status)
        ->toBe(SubscriptionPayment::STATUS_REJECTED)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_REJECTED);

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.midtrans.com/pay/kedua');

    $second = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->where('status', SubscriptionPayment::STATUS_PENDING)
        ->firstOrFail();

    expect($second->id)->not->toBe($first->id)
        ->and($second->gateway_order_id)->not->toBe($first->gateway_order_id);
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

it('merekonsiliasi status gateway yang tertunda tanpa mengubah status terminal', function () {
    fakeMidtransChargeForTest();

    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 180_000,
    ]);
    $fixture = billingFixtureForTest(
        Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail(),
        $plan,
    );

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.midtrans.com/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    Http::fake([
        '*/v2/*/status' => Http::response(midtransPayloadForTest(
            (string) $payment->gateway_order_id,
            180_000,
        ), 200),
    ]);

    Artisan::call('subscriptions:reconcile-midtrans');
    expect(Artisan::output())->toContain('Pembayaran Midtrans diperiksa: 1');

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id)->status)
        ->toBe(SubscriptionPayment::STATUS_PAID)
        ->and(Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id)->status)
        ->toBe(Subscription::STATUS_ACTIVE);

    Artisan::call('subscriptions:reconcile-midtrans');
    expect(Artisan::output())->toContain('Pembayaran Midtrans diperiksa: 0 dari 0');
});

it('menolak konfirmasi ganda pada layanan tagihan', function () {
    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 200_000,
    ]);
    $fixture = billingFixtureForTest(
        $legacy,
        $plan,
        SubscriptionInvoice::STATUS_PENDING_VERIFICATION,
    );
    $payment = SubscriptionPayment::query()->create([
        'invoice_id' => $fixture['invoice']->id,
        'payment_number' => 'PAY-TEST-'.Str::random(8),
        'amount' => $fixture['invoice']->amount,
        'gateway' => SubscriptionPayment::GATEWAY_MIDTRANS,
        'gateway_order_id' => 'INV-TEST-ORDER-'.Str::random(8),
        'status' => SubscriptionPayment::STATUS_PENDING,
        'submitted_at' => now(),
    ]);

    $admin = platformAdminForTest();
    app(TenantContext::class)->clear();
    $this->actingAs($admin);

    $service = app(SubscriptionBillingService::class);
    $service->approvePayment($fixture['invoice']);

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id)->status)
        ->toBe(SubscriptionPayment::STATUS_PAID)
        ->and(AuditLog::withoutGlobalScope('tenant')
            ->where('action', 'platform.subscription_payment_approved')
            ->where('user_id', $admin->id)
            ->count())->toBe(1);

    expect(fn () => $service->approvePayment($fixture['invoice']))
        ->toThrow(ValidationException::class);
});

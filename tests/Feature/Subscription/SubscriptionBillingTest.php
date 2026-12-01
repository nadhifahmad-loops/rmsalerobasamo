<?php

use App\Models\AuditLog;
use App\Models\PaymentWebhookEvent;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SubscriptionBillingNotification;
use App\Services\SubscriptionBillingService;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\WithTenantContext;

uses(WithTenantContext::class);

beforeEach(function () {
    config()->set('services.xendit.secret_key', 'test-secret-key');
    config()->set('services.xendit.callback_token', 'test-callback-token');
    config()->set('services.xendit.business_id', 'test-business-id');
    config()->set('billing.gateway', 'xendit');
});

/**
 * @return array{user: User, subscription: Subscription, invoice: SubscriptionInvoice}
 */
function billingFixtureForTest(
    Tenant $tenant,
    SubscriptionPlan $plan,
    string $invoiceStatus = SubscriptionInvoice::STATUS_PENDING,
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
            'status' => Subscription::STATUS_TRIALING,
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

function fakeXenditCheckoutForTest(string $redirectUrl = 'https://sandbox.xendit.co/pay/mock'): void
{
    Http::fake([
        '*/sessions' => Http::response([
            'payment_session_id' => 'ps-'.Str::lower(Str::random(10)),
            'payment_link_url' => $redirectUrl,
            'status' => 'ACTIVE',
            'expires_at' => now()->addDay()->toIso8601String(),
        ], 201),
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @param  array<string, mixed>  $dataOverrides
 */
function xenditCompletedPayloadForTest(
    string $referenceId,
    int $amount,
    string $event = 'payment_session.completed',
    array $overrides = [],
    array $dataOverrides = [],
): array {
    return array_merge([
        'event' => $event,
        'business_id' => 'test-business-id',
        'created' => now()->toIso8601String(),
        'data' => array_merge([
            'payment_session_id' => 'ps-'.Str::lower(Str::random(10)),
            'reference_id' => $referenceId,
            'status' => $event === 'payment_session.expired' ? 'EXPIRED' : 'COMPLETED',
            'amount' => $amount,
            'currency' => 'IDR',
            'payment_id' => 'pay-'.Str::lower(Str::random(10)),
        ], $dataOverrides),
    ], $overrides);
}

function notifyXenditForTest(array $payload, ?string $token = 'test-callback-token')
{
    return test()->postJson(route('billing.gateway.notify', ['gateway' => 'xendit']), $payload, [
        'x-callback-token' => $token ?? '',
    ]);
}

it('mengisolasi tagihan antar tenant dan menolak pembayaran lintas tenant', function () {
    fakeXenditCheckoutForTest();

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
    fakeXenditCheckoutForTest();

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
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    Http::assertSent(fn ($request) => data_get($request->data(), 'amount') === 175_000);

    expect($payment->amount)->toBe(175_000)
        ->and($payment->gateway)->toBe(SubscriptionPayment::GATEWAY_XENDIT)
        ->and($payment->gateway_order_id)->toStartWith($fixture['invoice']->invoice_number)
        ->and($payment->gateway_checkout_id)->toStartWith('ps-')
        ->and($payment->status)->toBe(SubscriptionPayment::STATUS_PENDING)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_AWAITING_PAYMENT);
});

it('mengizinkan tenant suspended membayar tetapi tetap menolak area POS', function () {
    fakeXenditCheckoutForTest();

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
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    expect(SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->count())->toBe(1);
});

it('mengaktifkan langganan dari webhook payment session completed dan menolak replay', function () {
    fakeXenditCheckoutForTest();

    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 200_000,
    ]);
    $trialEnd = now()->addDays(3);
    $fixture = billingFixtureForTest($legacy, $plan, SubscriptionInvoice::STATUS_PENDING, $trialEnd);

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();
    $payload = xenditCompletedPayloadForTest((string) $payment->gateway_order_id, 200_000);

    notifyXenditForTest($payload)->assertOk()->assertJson(['status' => 'ok']);

    $paid = SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id);
    $subscription = Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id);
    $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id);

    expect($paid->status)->toBe(SubscriptionPayment::STATUS_PAID)
        ->and($paid->gateway_reference)->toBe($payload['data']['payment_id'])
        ->and($paid->paid_at)->not->toBeNull()
        ->and($paid->verified_by)->toBeNull()
        ->and($subscription->status)->toBe(Subscription::STATUS_ACTIVE)
        ->and($subscription->current_period_start->toDateString())->toBe($trialEnd->toDateString())
        ->and($subscription->current_period_end->toDateString())->toBe($trialEnd->copy()->addMonth()->toDateString())
        ->and($invoice->status)->toBe(SubscriptionInvoice::STATUS_PAID)
        ->and(PaymentWebhookEvent::query()->where('status', PaymentWebhookEvent::STATUS_PROCESSED)->count())->toBe(1);

    expect(AuditLog::withoutGlobalScope('tenant')
        ->where('action', 'subscription.payment_succeeded')
        ->whereNull('tenant_id')
        ->whereNull('user_id')
        ->count())->toBe(1);

    notifyXenditForTest($payload)->assertOk()->assertJson(['status' => 'duplicate']);

    expect(SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->count())->toBe(1)
        ->and(PaymentWebhookEvent::query()->count())->toBe(1)
        ->and(AuditLog::withoutGlobalScope('tenant')
            ->where('action', 'subscription.payment_succeeded')
            ->count())->toBe(1);
});

it('menolak webhook dengan callback token salah atau nominal tidak cocok', function () {
    fakeXenditCheckoutForTest();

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
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    notifyXenditForTest(
        xenditCompletedPayloadForTest((string) $payment->gateway_order_id, 150_000),
        'tanda-tangan-palsu',
    )->assertForbidden()->assertJson(['status' => 'invalid_signature']);

    notifyXenditForTest(xenditCompletedPayloadForTest(
        (string) $payment->gateway_order_id,
        1,
        'payment_session.completed',
        [],
        ['created' => now()->addSecond()->toIso8601String()],
    ))->assertUnprocessable()->assertJson(['status' => 'amount_mismatch']);

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id)->status)
        ->toBe(SubscriptionPayment::STATUS_PENDING)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_AWAITING_PAYMENT)
        ->and(PaymentWebhookEvent::query()->where('status', PaymentWebhookEvent::STATUS_REJECTED)->count())
        ->toBe(1)
        ->and(PaymentWebhookEvent::query()->where('status', PaymentWebhookEvent::STATUS_FAILED)->count())
        ->toBe(1);
});

it('menolak pembayaran expire dan mengizinkan pembayaran ulang', function () {
    Http::fake([
        '*/sessions' => Http::sequence()
            ->push([
                'payment_session_id' => 'ps-pertama',
                'payment_link_url' => 'https://sandbox.xendit.co/pay/pertama',
            ], 201)
            ->push([
                'payment_session_id' => 'ps-kedua',
                'payment_link_url' => 'https://sandbox.xendit.co/pay/kedua',
            ], 201),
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
        ->assertRedirect('https://sandbox.xendit.co/pay/pertama');

    $first = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    notifyXenditForTest(xenditCompletedPayloadForTest(
        (string) $first->gateway_order_id,
        150_000,
        'payment_session.expired',
    ))->assertOk();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($first->id)->status)
        ->toBe(SubscriptionPayment::STATUS_EXPIRED)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_EXPIRED);

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.xendit.co/pay/kedua');

    $second = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->where('status', SubscriptionPayment::STATUS_PENDING)
        ->firstOrFail();

    expect($second->id)->not->toBe($first->id)
        ->and($second->gateway_order_id)->not->toBe($first->gateway_order_id);
});

it('menandai invoice refunded ketika gateway mengirim refund succeeded', function () {
    fakeXenditCheckoutForTest();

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
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    $paidPayload = xenditCompletedPayloadForTest((string) $payment->gateway_order_id, 180_000);
    notifyXenditForTest($paidPayload)->assertOk();

    notifyXenditForTest(xenditCompletedPayloadForTest(
        (string) $payment->gateway_order_id,
        180_000,
        'refund.succeeded',
        [],
        [
            'refund_id' => 'refund-'.Str::lower(Str::random(8)),
            'status' => 'SUCCEEDED',
            'payment_id' => $paidPayload['data']['payment_id'],
        ],
    ))->assertOk();

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id)->status)
        ->toBe(SubscriptionPayment::STATUS_REFUNDED)
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($fixture['invoice']->id)->status)
        ->toBe(SubscriptionInvoice::STATUS_REFUNDED)
        ->and(Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id)->status)
        ->toBe(Subscription::STATUS_PAST_DUE);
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
        'status' => Subscription::STATUS_TRIALING,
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
        'status' => Subscription::STATUS_TRIALING,
        'trial_ends_at' => now()->subDay(),
        'grandfathered' => true,
    ]);

    Artisan::call('subscriptions:generate-invoices');

    expect(Artisan::output())->toContain('Invoice dibuat: 0')
        ->and(SubscriptionInvoice::query()->count())->toBe(0)
        ->and(Subscription::query()->findOrFail($subscription->id)->status)->toBe(Subscription::STATUS_TRIALING);
});

it('merekonsiliasi status gateway yang tertunda tanpa mengubah status terminal', function () {
    fakeXenditCheckoutForTest();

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
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    Http::fake([
        '*/sessions/*' => Http::response([
            'payment_session_id' => $payment->gateway_checkout_id,
            'reference_id' => $payment->gateway_order_id,
            'status' => 'COMPLETED',
            'amount' => 180_000,
            'currency' => 'IDR',
            'payment_id' => 'pay-reconcile',
        ], 200),
    ]);

    Artisan::call('subscriptions:reconcile-gateway', ['--gateway' => 'xendit']);
    expect(Artisan::output())->toContain('Pembayaran xendit diperiksa: 1');

    expect(SubscriptionPayment::withoutGlobalScope('tenant')->findOrFail($payment->id)->status)
        ->toBe(SubscriptionPayment::STATUS_PAID)
        ->and(Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id)->status)
        ->toBe(Subscription::STATUS_ACTIVE);

    Artisan::call('subscriptions:reconcile-gateway', ['--gateway' => 'xendit']);
    expect(Artisan::output())->toContain('Pembayaran xendit diperiksa: 0 dari 0');
});

it('menangguhkan tenant setelah masa tenggang dan memulihkan akses saat pembayaran lunas', function () {
    fakeXenditCheckoutForTest();

    $tenant = Tenant::factory()->create(['status' => Tenant::STATUS_ACTIVE]);
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
    ]);
    $fixture = billingFixtureForTest($tenant, $plan);

    Subscription::withoutGlobalScope('tenant')->whereKey($fixture['subscription']->id)->update([
        'status' => Subscription::STATUS_PAST_DUE,
        'grace_until' => now()->subDay(),
    ]);

    Artisan::call('subscriptions:process-lifecycle');
    expect(Artisan::output())->toContain('Langganan berakhir: 1');

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_SUSPENDED)
        ->and(Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id)->status)
        ->toBe(Subscription::STATUS_EXPIRED);

    $this->actingAs($fixture['user'])
        ->post(route('subscription.invoices.pay', $fixture['invoice']->id))
        ->assertRedirect('https://sandbox.xendit.co/pay/mock');

    $payment = SubscriptionPayment::withoutGlobalScope('tenant')
        ->where('invoice_id', $fixture['invoice']->id)
        ->firstOrFail();

    notifyXenditForTest(xenditCompletedPayloadForTest((string) $payment->gateway_order_id, 150_000))
        ->assertOk();

    expect($tenant->fresh()->status)->toBe(Tenant::STATUS_ACTIVE)
        ->and(Subscription::withoutGlobalScope('tenant')->findOrFail($fixture['subscription']->id)->status)
        ->toBe(Subscription::STATUS_ACTIVE);
});

it('mengirim email invoice terbit sekali dan hanya ke penerima yang valid', function () {
    Notification::fake();

    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 150_000,
        'interval_months' => 1,
    ]);
    $tenant = Tenant::factory()->create(['email' => 'owner@example.test']);
    $context = app(TenantContext::class);
    $previous = $context->tenant();
    $context->set($tenant);

    try {
        User::factory()->owner()->create(['email' => 'tenant-owner@example.test']);
        $subscription = Subscription::query()->create([
            'plan_id' => $plan->id,
            'status' => Subscription::STATUS_TRIALING,
            'trial_ends_at' => now()->subDay(),
        ]);
    } finally {
        $context->set($previous);
    }

    Artisan::call('subscriptions:generate-invoices');

    expect(Artisan::output())->toContain('Invoice dibuat: 1')
        ->and(SubscriptionInvoice::withoutGlobalScope('tenant')->where('subscription_id', $subscription->id)->firstOrFail()->tenant_id)
        ->toBe($tenant->id);

    Notification::assertSentOnDemand(SubscriptionBillingNotification::class, 1);
    Notification::assertSentOnDemand(SubscriptionBillingNotification::class, function (SubscriptionBillingNotification $notification) {
        return str_contains($notification->subject, 'Invoice langganan');
    });
});

it('menolak konfirmasi ganda pada layanan tagihan', function () {
    $legacy = Tenant::query()->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $plan = SubscriptionPlan::query()->create([
        'name' => 'Paket Reguler',
        'code' => 'reguler',
        'price' => 200_000,
    ]);
    $fixture = billingFixtureForTest($legacy, $plan, SubscriptionInvoice::STATUS_AWAITING_PAYMENT);
    $payment = SubscriptionPayment::query()->create([
        'invoice_id' => $fixture['invoice']->id,
        'payment_number' => 'PAY-TEST-'.Str::random(8),
        'amount' => $fixture['invoice']->amount,
        'gateway' => SubscriptionPayment::GATEWAY_XENDIT,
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
            ->where('action', 'subscription.payment_succeeded')
            ->where('user_id', $admin->id)
            ->count())->toBe(1);

    expect(fn () => $service->approvePayment($fixture['invoice']))
        ->toThrow(ValidationException::class);
});

<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PaymentGatewayTransaction;
use App\Models\PaymentWebhookEvent;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\Gateways\GatewayRegistry;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(GatewayRegistry $registry): Response
    {
        $mrr = DB::table('subscriptions')
            ->join('subscription_plans', 'subscription_plans.id', '=', 'subscriptions.plan_id')
            ->where('subscriptions.status', Subscription::STATUS_ACTIVE)
            ->sum('subscription_plans.price');

        $revenue = SubscriptionPayment::withoutGlobalScope('tenant')
            ->where('status', SubscriptionPayment::STATUS_PAID)
            ->sum('amount');

        $statusCounts = DB::table('tenants')
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $subscriptionCounts = DB::table('subscriptions')
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $recentInvoices = DB::table('subscription_invoices')
            ->join('tenants', 'tenants.id', '=', 'subscription_invoices.tenant_id')
            ->when(request()->string('status')->toString() !== '', function ($query): void {
                $query->where('subscription_invoices.status', request()->string('status')->toString());
            })
            ->orderByDesc('subscription_invoices.id')
            ->limit(10)
            ->get([
                'subscription_invoices.id',
                'subscription_invoices.invoice_number',
                'subscription_invoices.amount',
                'subscription_invoices.status',
                'subscription_invoices.created_at',
                'tenants.name as tenant_name',
            ]);

        // Agregasi dilakukan di PHP agar portabel antara SQLite (test) dan MySQL.
        $revenueByPeriod = SubscriptionPayment::withoutGlobalScope('tenant')
            ->where('status', SubscriptionPayment::STATUS_PAID)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subMonths(5)->startOfMonth())
            ->get(['paid_at', 'amount'])
            ->groupBy(fn (SubscriptionPayment $payment) => $payment->paid_at->format('Y-m'))
            ->map(fn ($payments, string $period) => [
                'period' => $period,
                'total' => (int) $payments->sum('amount'),
            ])
            ->values();

        $paymentMethods = SubscriptionPayment::withoutGlobalScope('tenant')
            ->select('payment_method', DB::raw('COUNT(*) as total'))
            ->where('status', SubscriptionPayment::STATUS_PAID)
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');

        $failedPayments = SubscriptionPayment::withoutGlobalScope('tenant')
            ->whereIn('status', [
                SubscriptionPayment::STATUS_FAILED,
                SubscriptionPayment::STATUS_EXPIRED,
                SubscriptionPayment::STATUS_CANCELED,
                SubscriptionPayment::STATUS_REFUNDED,
            ])
            ->orderByDesc('id')
            ->limit(8)
            ->get(['id', 'payment_number', 'amount', 'status', 'gateway_status', 'created_at']);

        $webhookEvents = PaymentWebhookEvent::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $gatewayName = (string) config('billing.gateway', 'xendit');
        $gatewayConfigured = $gatewayName === 'xendit'
            ? (string) config('services.xendit.secret_key') !== ''
                && (string) config('services.xendit.callback_token') !== ''
            : (string) config('services.midtrans.server_key') !== '';

        $activePlans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'price']);

        return Inertia::render('platform/dashboard', [
            'metrics' => [
                'mrr' => (int) $mrr,
                'revenue' => (int) $revenue,
                'tenants' => (int) ($statusCounts->get(Tenant::STATUS_ACTIVE, 0)
                    + $statusCounts->get(Tenant::STATUS_SUSPENDED, 0)
                    + $statusCounts->get(Tenant::STATUS_INACTIVE, 0)),
                'awaiting_payment' => (int) DB::table('subscription_invoices')
                    ->where('status', SubscriptionInvoice::STATUS_AWAITING_PAYMENT)
                    ->count(),
                'failed_payments' => (int) SubscriptionPayment::withoutGlobalScope('tenant')
                    ->whereIn('status', [
                        SubscriptionPayment::STATUS_FAILED,
                        SubscriptionPayment::STATUS_EXPIRED,
                        SubscriptionPayment::STATUS_CANCELED,
                        SubscriptionPayment::STATUS_REFUNDED,
                    ])
                    ->count(),
                'gateway_transactions' => (int) PaymentGatewayTransaction::query()->count(),
            ],
            'status_counts' => [
                'active' => (int) $statusCounts->get(Tenant::STATUS_ACTIVE, 0),
                'suspended' => (int) $statusCounts->get(Tenant::STATUS_SUSPENDED, 0),
                'inactive' => (int) $statusCounts->get(Tenant::STATUS_INACTIVE, 0),
            ],
            'subscription_counts' => [
                'trialing' => (int) $subscriptionCounts->get(Subscription::STATUS_TRIALING, 0),
                'active' => (int) $subscriptionCounts->get(Subscription::STATUS_ACTIVE, 0),
                'past_due' => (int) $subscriptionCounts->get(Subscription::STATUS_PAST_DUE, 0),
                'expired' => (int) $subscriptionCounts->get(Subscription::STATUS_EXPIRED, 0),
                'canceled' => (int) $subscriptionCounts->get(Subscription::STATUS_CANCELED, 0),
                'suspended' => (int) $subscriptionCounts->get(Subscription::STATUS_SUSPENDED, 0),
            ],
            'revenue_by_period' => $revenueByPeriod,
            'payment_methods' => $paymentMethods,
            'failed_payments_list' => $failedPayments,
            'webhook_events' => $webhookEvents,
            'gateway' => [
                'name' => $gatewayName,
                'available' => $registry->names(),
                'configured' => $gatewayConfigured,
            ],
            'pending_invoices' => $recentInvoices,
            'active_plans' => $activePlans,
        ]);
    }
}

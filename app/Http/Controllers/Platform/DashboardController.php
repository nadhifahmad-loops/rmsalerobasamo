<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(): Response
    {
        $mrr = DB::table('subscriptions')
            ->join('subscription_plans', 'subscription_plans.id', '=', 'subscriptions.plan_id')
            ->where('subscriptions.status', 'active')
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

        $pendingInvoices = DB::table('subscription_invoices')
            ->join('tenants', 'tenants.id', '=', 'subscription_invoices.tenant_id')
            ->where('subscription_invoices.status', 'pending_verification')
            ->orderByDesc('subscription_invoices.id')
            ->limit(8)
            ->get([
                'subscription_invoices.id',
                'subscription_invoices.invoice_number',
                'subscription_invoices.amount',
                'subscription_invoices.created_at',
                'tenants.name as tenant_name',
            ]);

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
                'pending_verification' => (int) DB::table('subscription_invoices')
                    ->where('status', 'pending_verification')
                    ->count(),
            ],
            'status_counts' => [
                'active' => (int) $statusCounts->get(Tenant::STATUS_ACTIVE, 0),
                'suspended' => (int) $statusCounts->get(Tenant::STATUS_SUSPENDED, 0),
                'inactive' => (int) $statusCounts->get(Tenant::STATUS_INACTIVE, 0),
            ],
            'subscription_counts' => [
                'trial' => (int) $subscriptionCounts->get('trial', 0),
                'active' => (int) $subscriptionCounts->get('active', 0),
                'past_due' => (int) $subscriptionCounts->get('past_due', 0),
                'cancelled' => (int) $subscriptionCounts->get('cancelled', 0),
            ],
            'pending_invoices' => $pendingInvoices,
            'active_plans' => $activePlans,
        ]);
    }
}

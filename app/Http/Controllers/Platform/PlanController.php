<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StorePlanRequest;
use App\Http\Requests\Platform\UpdatePlanRequest;
use App\Models\AuditLog;
use App\Models\SubscriptionPlan;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/plans', [
            'plans' => SubscriptionPlan::query()
                ->withCount(['subscriptions as subscriptions_count' => fn ($query) => $query->withoutGlobalScope('tenant')])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function store(StorePlanRequest $request): RedirectResponse
    {
        $plan = SubscriptionPlan::query()->create($request->validated());

        AuditLog::recordPlatform('platform.plan_created', 'subscription_plan', $plan->id, [
            'name' => $plan->name,
            'price' => $plan->price,
        ]);

        return redirect()->route('platform.plans.index')->with('success', 'Paket berhasil dibuat.');
    }

    public function update(UpdatePlanRequest $request, SubscriptionPlan $plan): RedirectResponse
    {
        $before = $plan->only(['name', 'price', 'interval_months', 'is_active']);
        $plan->update($request->validated());

        AuditLog::recordPlatform('platform.plan_updated', 'subscription_plan', $plan->id, [
            'before' => $before,
            'after' => $plan->only(['name', 'price', 'interval_months', 'is_active']),
        ]);

        return redirect()->route('platform.plans.index')->with('success', 'Paket berhasil diperbarui.');
    }

    public function toggle(SubscriptionPlan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        AuditLog::recordPlatform('platform.plan_toggled', 'subscription_plan', $plan->id, [
            'is_active' => $plan->is_active,
        ]);

        return redirect()->route('platform.plans.index')->with('success', 'Status paket berhasil diubah.');
    }
}

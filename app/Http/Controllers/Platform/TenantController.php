<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateTenantStatusRequest;
use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TenantController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $tenants = Tenant::query()
            ->with(['subscription' => fn ($query) => $query->withoutGlobalScope('tenant')->with('plan')])
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term);
                });
            })
            ->orderByDesc('id')
            ->paginate((int) config('pos.billing.page_size', 15))
            ->withQueryString();

        return Inertia::render('platform/tenants', [
            'tenants' => $tenants,
            'filters' => ['search' => $search],
        ]);
    }

    public function show(Tenant $tenant): Response
    {
        $subscription = Subscription::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->with('plan')
            ->first();

        $invoices = SubscriptionInvoice::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->with(['payments' => fn ($query) => $query->withoutGlobalScope('tenant')->orderByDesc('id')])
            ->orderByDesc('id')
            ->get();

        return Inertia::render('platform/tenants/show', [
            'tenant' => $tenant,
            'subscription' => $subscription,
            'invoices' => $invoices,
        ]);
    }

    public function updateStatus(UpdateTenantStatusRequest $request, Tenant $tenant): RedirectResponse
    {
        $previous = $tenant->status;
        $tenant->update(['status' => $request->validated('status')]);

        AuditLog::recordPlatform('platform.tenant_status_updated', 'tenant', $tenant->id, [
            'from' => $previous,
            'to' => $tenant->status,
        ]);

        return redirect()->route('platform.tenants.show', $tenant)->with('success', 'Status tenant berhasil diperbarui.');
    }
}

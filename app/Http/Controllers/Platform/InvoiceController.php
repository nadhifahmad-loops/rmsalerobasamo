<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\RejectPaymentRequest;
use App\Models\SubscriptionInvoice;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class InvoiceController extends Controller
{
    public function __construct(private readonly SubscriptionBillingService $billing) {}

    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString();

        $invoices = DB::table('subscription_invoices')
            ->join('tenants', 'tenants.id', '=', 'subscription_invoices.tenant_id')
            ->when($status !== '', fn ($query) => $query->where('subscription_invoices.status', $status))
            ->orderByDesc('subscription_invoices.id')
            ->paginate((int) config('pos.billing.page_size', 15))
            ->withQueryString();

        return Inertia::render('platform/invoices', [
            'invoices' => $invoices,
            'filters' => ['status' => $status],
        ]);
    }

    public function show(int $invoice): Response
    {
        $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($invoice);
        $invoice->load([
            'tenant',
            'subscription' => fn ($query) => $query->withoutGlobalScope('tenant')->with('plan'),
            'payments' => fn ($query) => $query->withoutGlobalScope('tenant')->orderByDesc('id'),
        ]);

        return Inertia::render('platform/invoices/show', [
            'invoice' => $invoice,
        ]);
    }

    public function approve(int $invoice): RedirectResponse
    {
        $this->billing->approvePayment(
            SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($invoice),
        );

        return redirect()->route('platform.invoices.show', $invoice)->with('success', 'Pembayaran disetujui. Langganan aktif.');
    }

    public function reject(RejectPaymentRequest $request, int $invoice): RedirectResponse
    {
        $this->billing->rejectPayment(
            SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($invoice),
            $request->validated('reason'),
        );

        return redirect()->route('platform.invoices.show', $invoice)->with('success', 'Pembayaran ditolak; tenant dapat mengirim bukti baru.');
    }
}

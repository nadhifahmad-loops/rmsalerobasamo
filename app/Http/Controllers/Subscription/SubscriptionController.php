<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscription\SubscriptionProofRequest;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Services\SubscriptionBillingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionBillingService $billing) {}

    public function index(): Response
    {
        $subscription = Subscription::query()->with('plan')->firstOrFail();

        $invoices = SubscriptionInvoice::query()
            ->with(['payments' => fn ($query) => $query->orderByDesc('id')])
            ->orderByDesc('id')
            ->paginate((int) config('pos.billing.page_size', 15))
            ->withQueryString();

        return Inertia::render('subscription/index', [
            'subscription' => $subscription,
            'invoices' => $invoices,
        ]);
    }

    public function proof(SubscriptionProofRequest $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $data = $request->validated();

        $this->billing->submitProof(
            $invoice,
            $data['proof'],
            $data['note'] ?? null,
        );

        return redirect()->route('subscription.index')->with('success', 'Bukti pembayaran dikirim. Menunggu verifikasi Super Admin.');
    }
}

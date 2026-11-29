<?php

namespace App\Http\Controllers\Subscription;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use Inertia\Inertia;
use Inertia\Response;

final class SubscriptionController extends Controller
{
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
}

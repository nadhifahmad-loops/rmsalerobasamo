<?php

use App\Http\Controllers\Subscription\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Tagihan tidak memakai tenant.active agar tenant suspended tetap dapat
// mengirim bukti pembayaran dan memulihkan akses.
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('subscription', [SubscriptionController::class, 'index'])->name('subscription.index');

    Route::post('subscription/invoices/{invoice}/proof', [SubscriptionController::class, 'proof'])
        ->middleware('can:manage-subscription')
        ->name('subscription.proof.store');
});

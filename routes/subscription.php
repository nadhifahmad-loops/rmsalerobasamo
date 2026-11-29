<?php

use App\Http\Controllers\Subscription\MidtransNotificationController;
use App\Http\Controllers\Subscription\PayInvoiceController;
use App\Http\Controllers\Subscription\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Callback gateway tidak memakai session/auth. Signature dan nominal
// diverifikasi di controller sebelum status pembayaran diubah.
Route::post('billing/midtrans/notify', MidtransNotificationController::class)
    ->name('billing.midtrans.notify');

// Tagihan tidak memakai tenant.active agar tenant suspended tetap dapat
// menyelesaikan pembayaran dan memulihkan akses.
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('subscription', [SubscriptionController::class, 'index'])->name('subscription.index');

    Route::post('subscription/invoices/{invoice}/pay', PayInvoiceController::class)
        ->middleware('can:manage-subscription')
        ->name('subscription.invoices.pay');
});

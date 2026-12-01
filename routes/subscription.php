<?php

use App\Http\Controllers\Subscription\PayInvoiceController;
use App\Http\Controllers\Subscription\PaymentGatewayNotificationController;
use App\Http\Controllers\Subscription\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Callback gateway tidak memakai session/auth. Signature, nominal, dan
// referensi diverifikasi di service sebelum status pembayaran diubah.
Route::post('billing/{gateway}/notify', PaymentGatewayNotificationController::class)
    ->where('gateway', 'xendit|midtrans')
    ->name('billing.gateway.notify');

// Tagihan tidak memakai tenant.active agar tenant suspended tetap dapat
// menyelesaikan pembayaran dan memulihkan akses.
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('subscription', [SubscriptionController::class, 'index'])->name('subscription.index');

    Route::post('subscription/invoices/{invoice}/pay', PayInvoiceController::class)
        ->middleware('can:manage-subscription')
        ->name('subscription.invoices.pay');
});

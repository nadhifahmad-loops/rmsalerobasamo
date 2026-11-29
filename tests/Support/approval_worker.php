<?php

/**
 * Worker CLI untuk uji konkurensi approval subscription.
 *
 * Dipanggil oleh SubscriptionApprovalConcurrencyTest dengan dua proses terpisah
 * yang memulai approvePayment pada timestamp yang sama. File ini bukan test dan
 * tidak boleh dipanggil di luar konteks pengujian MySQL.
 */

use App\Models\SubscriptionInvoice;
use App\Services\SubscriptionBillingService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$invoiceId = (int) ($argv[1] ?? 0);
$adminId = (int) ($argv[2] ?? 0);
$startAt = (float) ($argv[3] ?? 0);
$resultPath = (string) ($argv[4] ?? '');

while (microtime(true) < $startAt) {
    usleep(20_000);
}

try {
    DB::statement('SET SESSION innodb_lock_wait_timeout = 20');

    Auth::loginUsingId($adminId);

    $invoice = SubscriptionInvoice::withoutGlobalScope('tenant')->findOrFail($invoiceId);
    app(SubscriptionBillingService::class)->approvePayment($invoice);

    $result = ['status' => 'ok'];
    $exitCode = 0;
} catch (Throwable $exception) {
    $result = [
        'status' => 'error',
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ];
    $exitCode = 1;
}

file_put_contents($resultPath, json_encode($result, JSON_THROW_ON_ERROR), LOCK_EX);

exit($exitCode);

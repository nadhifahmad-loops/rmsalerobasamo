<?php

use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Unit suite sengaja dipakai: RefreshDatabase akan menjalankan migrate:fresh
// dan menghapus seluruh data pada DB MySQL yang dipakai uji konkurensi ini.
// Test tidak mewarisi TestCase agar tidak menjalankan query tenant sebelum
// migrasi ketika dijalankan bersama suite SQLite yang dilewati.
it('hanya mengizinkan satu approval saat dua verifier menyetujui invoice yang sama bersamaan di MySQL', function () {
    if (! filter_var(getenv('POS_MYSQL_CONCURRENCY_TEST'), FILTER_VALIDATE_BOOL)) {
        $this->markTestSkipped('Uji ini hanya berjalan pada MySQL dengan POS_MYSQL_CONCURRENCY_TEST=true.');
    }

    // Laravel memasang error/exception handler global pada saat bootstrap.
    // PHPUnit menandai test sebagai risky bila handler tidak dikembalikan.
    set_error_handler(static fn (): bool => false);
    restore_error_handler();
    set_exception_handler(static function (): void {});
    restore_exception_handler();
    $bootstrapped = false;

    require_once dirname(__DIR__, 2).'/vendor/autoload.php';

    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $bootstrapped = true;

    if (config('database.default') !== 'mysql') {
        restore_error_handler();
        restore_exception_handler();

        $this->markTestSkipped('Koneksi default bukan MySQL.');
    }

    $connectionName = 'pos_concurrency';
    config()->set('database.connections.'.$connectionName, [
        ...config('database.connections.mysql'),
        'name' => $connectionName,
    ]);
    DB::purge($connectionName);

    $db = DB::connection($connectionName);
    $db->getPdo();

    $context = app(TenantContext::class);
    $previousTenant = $context->tenant();
    $tenant = Tenant::on($connectionName)->where('slug', 'rm-salero-basamo-jati')->firstOrFail();
    $context->set($tenant);

    $suffix = strtolower(Str::random(10));
    $tempDir = sys_get_temp_dir().'/pos-concurrency-'.$suffix;
    mkdir($tempDir, 0700, true);

    $planId = null;
    $subscriptionId = null;
    $invoiceId = null;
    $paymentId = null;
    $adminId = null;
    $processes = [];

    try {
        $periodStart = now()->subDay();

        $plan = new SubscriptionPlan;
        $plan->setConnection($connectionName);
        $plan->fill([
            'name' => 'Concurrent Plan '.$suffix,
            'code' => 'conc-'.$suffix,
            'description' => 'Fixture uji konkurensi approval.',
            'price' => 300_000,
            'interval_months' => 1,
            'is_active' => true,
            'sort_order' => 999,
        ])->save();
        $planId = (int) $plan->id;

        $subscription = new Subscription;
        $subscription->setConnection($connectionName);
        $subscription->fill([
            'plan_id' => $planId,
            'status' => Subscription::STATUS_TRIAL,
            'trial_ends_at' => $periodStart,
        ])->save();
        $subscriptionId = (int) $subscription->id;

        $invoice = new SubscriptionInvoice;
        $invoice->setConnection($connectionName);
        $invoice->fill([
            'subscription_id' => $subscriptionId,
            'plan_id' => $planId,
            'invoice_number' => 'CONC-'.strtoupper($suffix),
            'plan_name' => $plan->name,
            'amount' => $plan->price,
            'period_start' => $periodStart,
            'period_end' => $periodStart->copy()->addMonth(),
            'due_at' => $periodStart,
            'status' => SubscriptionInvoice::STATUS_PENDING_VERIFICATION,
        ])->save();
        $invoiceId = (int) $invoice->id;

        $payment = new SubscriptionPayment;
        $payment->setConnection($connectionName);
        $payment->fill([
            'invoice_id' => $invoiceId,
            'payment_number' => 'CONCPAY-'.strtoupper($suffix),
            'amount' => $invoice->amount,
            'payment_method' => 'TRANSFER',
            'proof_path' => 'subscription-proofs/concurrent-'.$suffix.'.png',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ])->save();
        $paymentId = (int) $payment->id;

        $admin = new User;
        $admin->setConnection($connectionName);
        $admin->fill([
            'tenant_id' => null,
            'name' => 'Concurrent Admin',
            'username' => 'concadmin_'.$suffix,
            'email' => 'concadmin_'.$suffix.'@example.test',
            'password' => Hash::make('ConcurrencyPassword123!'),
            'role_id' => $db->table('roles')->where('name', 'owner')->value('id'),
            'is_active' => true,
        ])->save();
        $adminId = (int) $admin->id;

        $adminEntry = new PlatformAdmin;
        $adminEntry->setConnection($connectionName);
        $adminEntry->fill([
            'user_id' => $adminId,
            'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
        ])->save();

        $context->clear();

        $mysql = config('database.connections.mysql');
        $env = getenv() ?: [];
        $env['DB_CONNECTION'] = 'mysql';
        $env['DB_HOST'] = (string) $mysql['host'];
        $env['DB_PORT'] = (string) $mysql['port'];
        $env['DB_DATABASE'] = (string) $mysql['database'];
        $env['DB_USERNAME'] = (string) $mysql['username'];
        $env['DB_PASSWORD'] = (string) $mysql['password'];
        $env['CACHE_STORE'] = 'array';
        $env['SESSION_DRIVER'] = 'array';
        $env['QUEUE_CONNECTION'] = 'sync';

        $worker = __DIR__.'/../Support/approval_worker.php';
        $startAt = microtime(true) + 2.0;
        $resultPaths = [];

        for ($i = 1; $i <= 2; $i++) {
            $resultPath = $tempDir.'/worker-'.$i.'.json';
            $resultPaths[] = $resultPath;

            $command = escapeshellarg(PHP_BINARY)
                .' '.escapeshellarg($worker)
                .' '.$invoiceId
                .' '.$adminId
                .' '.sprintf('%.6F', $startAt)
                .' '.escapeshellarg($resultPath);

            $processes[] = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, base_path(), $env);

            fclose($pipes[0]);
        }

        $deadline = microtime(true) + 60;

        do {
            $running = false;

            foreach ($processes as $process) {
                if (is_resource($process) && proc_get_status($process)['running']) {
                    $running = true;
                }
            }

            if (! $running) {
                break;
            }

            usleep(50_000);
        } while (microtime(true) < $deadline);

        $results = [];

        foreach ($resultPaths as $resultPath) {
            $results[] = is_file($resultPath)
                ? json_decode((string) file_get_contents($resultPath), true)
                : null;
        }

        $successes = collect($results)->where('status', 'ok')->count();
        $errors = collect($results)
            ->where('status', 'error')
            ->values()
            ->all();

        expect($results)->not->toContain(null)
            ->and($successes)->toBe(1)
            ->and($errors)->toHaveCount(1)
            ->and($errors[0]['class'] ?? null)->toBe(ValidationException::class)
            ->and($errors[0]['message'] ?? null)->toContain('menunggu verifikasi');

        $invoiceRow = $db->table('subscription_invoices')->where('id', $invoiceId)->firstOrFail();
        $paymentRows = $db->table('subscription_payments')->where('invoice_id', $invoiceId)->get();
        $subscriptionRow = $db->table('subscriptions')->where('id', $subscriptionId)->firstOrFail();
        $auditCount = $db->table('audit_logs')
            ->where('action', 'platform.subscription_payment_approved')
            ->where('entity_type', 'subscription_payment')
            ->where('entity_id', $paymentId)
            ->whereNull('tenant_id')
            ->count();

        expect($invoiceRow->status)->toBe(SubscriptionInvoice::STATUS_PAID)
            ->and($paymentRows)->toHaveCount(1)
            ->and($paymentRows->first()->status)->toBe(SubscriptionPayment::STATUS_PAID)
            ->and((int) $paymentRows->first()->verified_by)->toBe($adminId)
            ->and($subscriptionRow->status)->toBe(Subscription::STATUS_ACTIVE)
            ->and($auditCount)->toBe(1);
    } finally {
        if ($bootstrapped) {
            restore_error_handler();
            restore_exception_handler();
        }

        if ($paymentId !== null) {
            $db->table('audit_logs')
                ->where('entity_type', 'subscription_payment')
                ->where('entity_id', $paymentId)
                ->delete();
        }

        if ($invoiceId !== null) {
            $db->table('subscription_payments')->where('invoice_id', $invoiceId)->delete();
            $db->table('subscription_invoices')->where('id', $invoiceId)->delete();
        }

        if ($subscriptionId !== null) {
            $db->table('subscriptions')->where('id', $subscriptionId)->delete();
        }

        if ($adminId !== null) {
            $db->table('platform_admins')->where('user_id', $adminId)->delete();
            $db->table('users')->where('id', $adminId)->delete();
        }

        if ($planId !== null) {
            $db->table('subscription_plans')->where('id', $planId)->delete();
        }

        foreach ($processes as $process) {
            if (! is_resource($process)) {
                continue;
            }

            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }

            proc_close($process);
        }

        foreach (glob($tempDir.'/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($tempDir)) {
            rmdir($tempDir);
        }

        $context->set($previousTenant);
    }
});

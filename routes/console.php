<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:generate-invoices')
    ->dailyAt('01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Webhook belum tersedia di staging lokal tanpa URL publik, sehingga status
// pembayaran disinkronkan lewat API gateway secara berkala.
Schedule::command('subscriptions:reconcile-gateway')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('subscriptions:process-lifecycle')
    ->dailyAt('02:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

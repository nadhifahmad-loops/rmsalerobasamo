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

// Jalur konfirmasi utama saat staging belum punya URL publik untuk webhook.
Schedule::command('subscriptions:reconcile-midtrans')
    ->hourly()
    ->withoutOverlapping();

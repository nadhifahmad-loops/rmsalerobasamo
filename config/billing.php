<?php

use App\Services\Gateways\XenditGateway;
use App\Services\MidtransGateway;

return [
    /*
     * Provider aktif untuk Standard Automated Payment. Adapter lain tetap
     * terdaftar agar provider bisa diganti tanpa mengubah service tagihan.
     */
    'gateway' => env('BILLING_GATEWAY', 'xendit'),

    'gateways' => [
        'xendit' => XenditGateway::class,
        'midtrans' => MidtransGateway::class,
    ],

    'currency' => 'IDR',

    'country' => 'ID',

    'return_urls' => [
        'xendit' => [
            'success' => env('XENDIT_SUCCESS_RETURN_URL'),
            'cancel' => env('XENDIT_CANCEL_RETURN_URL'),
        ],
    ],

    /* Masa tunggu setelah jatuh tempo sebelum tenant disuspend. */
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 5),

    'notifications' => [
        'enabled' => (bool) env('BILLING_EMAIL_ENABLED', true),
    ],
];

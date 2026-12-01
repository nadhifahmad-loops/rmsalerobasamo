<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateBillingSettingsRequest;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Support\BillingSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BillingSettingsController extends Controller
{
    public function __construct(private readonly BillingSettings $settings) {}

    public function index(): Response
    {
        $gateway = (string) config('billing.gateway', 'xendit');

        if ($gateway === 'xendit') {
            $credentialsConfigured = (string) config('services.xendit.secret_key') !== '';
            $webhookConfigured = (string) config('services.xendit.callback_token') !== '';
        } else {
            $credentialsConfigured = (string) config('services.midtrans.server_key') !== '';
            $webhookConfigured = $credentialsConfigured;
        }

        return Inertia::render('platform/billing-settings', [
            'settings' => [
                'grace_days' => $this->settings->graceDays(),
            ],
            'gateway' => [
                'name' => $gateway,
                'credentials_configured' => $credentialsConfigured,
                'webhook_configured' => $webhookConfigured,
                'webhook_url' => route('billing.gateway.notify', ['gateway' => $gateway]),
            ],
        ]);
    }

    public function update(UpdateBillingSettingsRequest $request): RedirectResponse
    {
        $days = (int) $request->integer('grace_days');

        PlatformSetting::query()->updateOrCreate(
            ['key' => PlatformSetting::KEY_GRACE_DAYS],
            ['value' => (string) $days],
        );

        AuditLog::recordPlatform('platform.billing_settings_updated', 'platform_setting', null, [
            'key' => PlatformSetting::KEY_GRACE_DAYS,
            'value' => $days,
        ]);

        return back()->with('success', 'Pengaturan tagihan diperbarui.');
    }
}

<?php

namespace App\Support;

use App\Models\PlatformSetting;

final class BillingSettings
{
    public function graceDays(): int
    {
        $value = PlatformSetting::query()
            ->where('key', PlatformSetting::KEY_GRACE_DAYS)
            ->value('value');

        if (! is_numeric($value)) {
            return max(1, (int) config('billing.grace_days', 5));
        }

        return max(1, min(30, (int) $value));
    }
}

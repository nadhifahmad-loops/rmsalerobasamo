<?php

namespace App\Http\Requests\Platform;

use App\Models\PlatformAdmin;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorization platform sengaja diduplikasi dari middleware agar endpoint
 * tetap terlindungi bila middleware pada route diubah kelak.
 */
abstract class PlatformRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || $user->tenant_id !== null) {
            return false;
        }

        return PlatformAdmin::query()
            ->where('user_id', $user->id)
            ->where('role', PlatformAdmin::ROLE_SUPER_ADMIN)
            ->exists();
    }
}

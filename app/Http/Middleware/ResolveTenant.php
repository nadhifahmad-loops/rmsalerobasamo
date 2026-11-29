<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan tenant dari user yang sudah login.
 *
 * Middleware ini tidak memvalidasi status langganan; itu menjadi tanggung
 * jawab middleware akses terpisah. Guest dan akun platform mendapat konteks
 * null agar tidak ada query tenant yang lolos diam-diam.
 */
final class ResolveTenant
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);
        $user = $request->user();

        if ($user === null || $user->tenant_id === null) {
            $context->set(null);

            return $next($request);
        }

        $tenant = Tenant::query()->find($user->tenant_id);

        if ($tenant === null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'login' => __('auth.inactive'),
            ]);
        }

        $context->set($tenant);

        return $next($request);
    }
}

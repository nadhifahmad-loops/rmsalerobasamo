<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak area POS bila request tidak memiliki tenant aktif.
 *
 * Akun platform tidak boleh memakai endpoint tenant, dan tenant yang
 * suspended/inactive tidak boleh melakukan operasi POS.
 */
final class EnsureActiveTenant
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = app(TenantContext::class)->tenant();

        if ($tenant === null) {
            abort(403, 'Akun platform tidak dapat mengakses area tenant.');
        }

        if ($tenant->status !== Tenant::STATUS_ACTIVE) {
            abort(403, 'Tenant tidak aktif.');
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\PlatformAdmin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate terpisah untuk area /platform.
 *
 * Super Admin bukan sekadar role owner di dalam tenant. Akun harus tidak
 * memiliki tenant dan terdaftar di platform_admins.
 */
final class EnsurePlatformAdmin
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->tenant_id !== null) {
            abort(403, 'Akses platform ditolak.');
        }

        $isPlatformAdmin = PlatformAdmin::query()
            ->where('user_id', $user->id)
            ->where('role', PlatformAdmin::ROLE_SUPER_ADMIN)
            ->exists();

        if (! $isPlatformAdmin) {
            abort(403, 'Akses platform ditolak.');
        }

        return $next($request);
    }
}

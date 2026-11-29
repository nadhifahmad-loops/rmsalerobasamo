<?php

use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

it('hanya platform admin yang dapat mengakses area platform', function () {
    Route::middleware(['web', 'auth', 'platform'])
        ->get('/__test/platform', fn () => 'ok');

    $owner = User::factory()->owner()->create();
    $platformUser = User::factory()->platform()->create();
    $outsider = User::factory()->platform()->create();

    $this->actingAs($owner)
        ->get('/__test/platform')
        ->assertForbidden();

    $this->actingAs($outsider)
        ->get('/__test/platform')
        ->assertForbidden();

    PlatformAdmin::query()->create([
        'user_id' => $platformUser->id,
        'role' => PlatformAdmin::ROLE_SUPER_ADMIN,
    ]);

    $this->actingAs($platformUser)
        ->get('/__test/platform')
        ->assertOk();
});

it('akun platform dapat mengubah profil dengan audit tanpa tenant', function () {
    $platformUser = User::factory()->platform()->create();

    $this->actingAs($platformUser)
        ->patch(route('profile.update'), [
            'name' => 'Super Admin Update',
            'email' => 'super-admin-update-'.Str::uuid()->toString().'@example.com',
        ])
        ->assertRedirect(route('profile.edit'));

    $log = DB::table('audit_logs')
        ->where('action', 'user.profile_updated')
        ->orderByDesc('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->tenant_id)->toBeNull()
        ->and($log->user_id)->toBe($platformUser->id)
        ->and($log->metadata)->toContain('changed_fields');
});

it('akun platform dapat mengubah password dengan audit tanpa tenant', function () {
    $platformUser = User::factory()->platform()->create();
    $newPassword = 'NewPassword123!x';

    $this->actingAs($platformUser)
        ->put(route('password.update'), [
            'current_password' => 'password',
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ])
        ->assertRedirect(route('password.edit'));

    $log = DB::table('audit_logs')
        ->where('action', 'user.password_changed')
        ->orderByDesc('id')
        ->first();

    expect(Hash::check($newPassword, $platformUser->fresh()->password))->toBeTrue()
        ->and($log)->not->toBeNull()
        ->and($log->tenant_id)->toBeNull()
        ->and($log->user_id)->toBe($platformUser->id);
});

it('audit platform menolak akun tenant dan konteks tenant', function () {
    $tenantUser = User::factory()->create();
    $this->actingAs($tenantUser);

    expect(fn () => AuditLog::recordPlatform('platform.test', 'user', $tenantUser->id))
        ->toThrow(RuntimeException::class);

    $platformUser = User::factory()->platform()->create();
    $this->actingAs($platformUser);
    app(TenantContext::class)->clear();

    expect(fn () => AuditLog::recordPlatform('platform.test', 'user', $platformUser->id))
        ->not->toThrow(RuntimeException::class);

    app(TenantContext::class)->set($tenantUser->tenant()->firstOrFail());

    expect(fn () => AuditLog::recordPlatform('platform.test', 'user', $platformUser->id))
        ->toThrow(RuntimeException::class);
});

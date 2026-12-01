<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessSetting;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Registrasi publik membuat tenant, owner, pengaturan usaha, dan subscription
 * trial dalam satu transaction. Kegagalan apa pun tidak menyisakan tenant
 * tanpa owner atau subscription.
 */
final class RegistrationService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, SubscriptionPlan $plan): Tenant
    {
        $slug = $this->availableSlug((string) $data['business_name']);
        $previous = $this->context->tenant();

        $tenant = DB::transaction(function () use ($data, $plan, $slug, $previous): Tenant {
            $tenant = Tenant::query()->create([
                'name' => $data['business_name'],
                'slug' => $slug,
                'business_type' => $data['business_type'] ?? null,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'status' => Tenant::STATUS_ACTIVE,
            ]);

            $this->context->set($tenant);

            try {
                BusinessSetting::query()->create([
                    'business_name' => $data['business_name'],
                    'phone' => $data['phone'] ?? null,
                ]);

                // Role owner harus ada agar gate tenant tetap berfungsi. Buat bila
                // database belum di-seed, tanpa mengizinkan input role dari browser.
                $ownerRole = Role::query()->firstOrCreate(['name' => 'owner']);

                $owner = User::query()->create([
                    'tenant_id' => $tenant->id,
                    'name' => $data['owner_name'],
                    'username' => $data['username'],
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role_id' => $ownerRole->id,
                    'is_active' => true,
                ]);

                $tenant->update(['owner_user_id' => $owner->id]);

                Subscription::query()->create([
                    'plan_id' => $plan->id,
                    'status' => Subscription::STATUS_TRIALING,
                    'trial_ends_at' => now()->addMonths((int) config('pos.billing.trial_months', 1)),
                    'grandfathered' => false,
                ]);

                AuditLog::record('tenant.registered', 'tenant', $tenant->id, [
                    'slug' => $tenant->slug,
                    'plan_id' => $plan->id,
                    'trial_months' => (int) config('pos.billing.trial_months', 1),
                ]);

                return $tenant->load('owner');
            } finally {
                $this->context->set($previous);
            }
        });

        return $tenant;
    }

    private function availableSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            throw new RuntimeException('Nama usaha tidak dapat dibuat menjadi slug.');
        }

        $slug = Str::limit($base, 90, '');
        $suffix = 1;

        while (Tenant::query()->where('slug', $slug)->exists()) {
            $suffix++;
            $slug = Str::limit($base, 85, '').'-'.$suffix;
        }

        return $slug;
    }
}

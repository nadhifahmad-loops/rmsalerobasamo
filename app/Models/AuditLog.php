<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class AuditLog extends Model
{
    use BelongsToTenant;

    /**
     * Audit logs are append-only records; they are never updated.
     */
    public const UPDATED_AT = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'metadata',
        'ip_address',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /**
     * The user who performed the action.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Record an audit entry for the currently authenticated user.
     *
     * Never pass passwords, tokens, or other secrets into $metadata.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $action,
        string $entityType,
        int|string|null $entityId = null,
        array $metadata = [],
    ): static {
        return static::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * Catat aksi Super Admin di luar konteks tenant.
     *
     * Ini satu-satunya penulisan audit tanpa tenant. Event/model guard sengaja
     * dilewati karena akun platform memang tidak memiliki tenant; query tenant
     * tetap tidak pernah melihat baris ini berkat global scope BelongsToTenant.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function recordPlatform(
        string $action,
        string $entityType,
        int|string|null $entityId = null,
        array $metadata = [],
    ): static {
        $user = auth()->user();

        if ($user === null || $user->tenant_id !== null) {
            throw new RuntimeException('Platform audit memerlukan akun platform yang login.');
        }

        if (app(TenantContext::class)->id() !== null) {
            throw new RuntimeException('Platform audit tidak boleh ditulis di dalam konteks tenant.');
        }

        /** @var static $log */
        $log = static::withoutEvents(function () use ($user, $action, $entityType, $entityId, $metadata): static {
            $log = new static;
            $log->forceFill([
                'tenant_id' => null,
                'user_id' => $user->id,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'metadata' => $metadata === [] ? null : $metadata,
                'ip_address' => request()?->ip(),
            ]);
            $log->save();

            return $log;
        });

        return $log;
    }

    /**
     * Catat konfirmasi otomatis dari payment gateway, tanpa akun login.
     *
     * Event dan model guard dilewati seperti pada recordPlatform(): callback
     * gateway memang bukan pengguna tenant dan tidak boleh terlihat di query
     * tenant. Jangan memasukkan kredensial atau payload gateway mentah.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function recordSystem(
        string $action,
        string $entityType,
        int|string|null $entityId = null,
        array $metadata = [],
    ): static {
        /** @var static $log */
        $log = static::withoutEvents(function () use ($action, $entityType, $entityId, $metadata): static {
            $log = new static;
            $log->forceFill([
                'tenant_id' => null,
                'user_id' => null,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'metadata' => $metadata === [] ? null : $metadata,
                'ip_address' => null,
            ]);
            $log->save();

            return $log;
        });

        return $log;
    }
}

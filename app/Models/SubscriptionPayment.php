<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SubscriptionPayment extends Model
{
    use BelongsToTenant, HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    public const GATEWAY_MIDTRANS = 'midtrans';

    public const METHOD_MIDTRANS = 'MIDTRANS';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'invoice_id',
        'payment_number',
        'amount',
        'payment_method',
        'gateway',
        'gateway_order_id',
        'gateway_reference',
        'gateway_status',
        'gateway_redirect_url',
        'proof_path',
        'note',
        'status',
        'submitted_at',
        'verified_at',
        'paid_at',
        'verified_by',
        'rejection_reason',
    ];

    /**
     * @var list<string>
     */
    protected $appends = ['proof_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SubscriptionInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class);
    }

    public function getProofUrlAttribute(): ?string
    {
        if ($this->proof_path === null || $this->proof_path === '') {
            return null;
        }

        return Storage::disk('public')->url($this->proof_path);
    }
}

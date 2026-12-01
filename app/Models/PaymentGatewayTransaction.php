<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak transaksi gateway untuk rekonsiliasi. Tidak menyimpan payload mentah
 * atau data kartu; hanya referensi dan status yang dibutuhkan audit.
 */
class PaymentGatewayTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'subscription_payment_id',
        'gateway',
        'reference_id',
        'gateway_transaction_id',
        'gateway_checkout_id',
        'type',
        'status',
        'amount',
        'currency',
        'channel',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'subscription_payment_id' => 'integer',
            'amount' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SubscriptionPayment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'subscription_payment_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    public const STATUS_SETTLEMENT = 'settlement';

    public const STATUS_REFUND = 'refund';

    protected $fillable = [
        'invoice_id',
        'amount',
        'status',
        'payment_type',
        'transaction_id',
        'order_id',
        'settlement_time',
        'paid_at',
        'note',
        'raw_payload',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'settlement_time' => 'datetime',
        'paid_at' => 'datetime',
        'raw_payload' => 'array',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isRefund(): bool
    {
        return $this->status === self::STATUS_REFUND;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Invoice extends Model
{
    use HasFactory;

    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_PAID = 'paid';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_UNPAID,
        self::STATUS_PARTIAL,
        self::STATUS_PAID,
        self::STATUS_OVERDUE,
        self::STATUS_CANCELLED,
        self::STATUS_VOID,
    ];

    /**
     * Status invoices that can still receive a payment.
     */
    public const PAYABLE_STATUSES = [
        self::STATUS_UNPAID,
        self::STATUS_PARTIAL,
        self::STATUS_OVERDUE,
    ];

    /**
     * Status invoices that are final and can never be paid or edited again.
     */
    public const CLOSED_STATUSES = [
        self::STATUS_CANCELLED,
        self::STATUS_VOID,
    ];

    protected $fillable = [
        'contract_id',
        'invoice_number',
        'billing_month',
        'period_start',
        'period_end',
        'is_prorated',
        'proration_days',
        'base_amount',
        'additional_fee',
        'additional_note',
        'total_amount',
        'amount_paid',
        'due_date',
        'status',
        'midtrans_snap_token',
        'midtrans_order_id',
        'payment_type',
        'transaction_id',
        'settlement_time',
        'paid_at',
        'cancelled_at',
        'voided_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'billing_month' => 'date',
        'period_start' => 'date',
        'period_end' => 'date',
        'is_prorated' => 'boolean',
        'proration_days' => 'integer',
        'base_amount' => 'decimal:2',
        'additional_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'due_date' => 'date',
        'settlement_time' => 'datetime',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest();
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isPartial(): bool
    {
        return $this->status === self::STATUS_PARTIAL;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isPayable(): bool
    {
        return in_array($this->status, self::PAYABLE_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_OVERDUE;
    }

    /**
     * Sisa tagihan yang masih harus dibayar.
     */
    public function remainingAmount(): float
    {
        return max(0, round((float) $this->total_amount - (float) $this->amount_paid, 2));
    }

    /**
     * Status default untuk invoice yang belum/tidak lunas.
     */
    public function unpaidStatus(): string
    {
        if ($this->isClosed()) {
            return $this->status;
        }

        return $this->due_date && $this->due_date->isBefore(now()->startOfDay())
            ? self::STATUS_OVERDUE
            : self::STATUS_UNPAID;
    }

    /**
     * Hitung ulang amount_paid dari ledger pembayaran, lalu tentukan status.
     * Refund/chargeback ditangani terpisah karena mengembalikan invoice ke
     * status belum lunas (lihat MidtransPaymentProcessor).
     */
    public function refreshPaymentStatus(): void
    {
        if ($this->isClosed()) {
            return;
        }

        $paid = (float) $this->payments()
            ->where('status', Payment::STATUS_SETTLEMENT)
            ->sum('amount');

        $refunded = (float) $this->payments()
            ->where('status', Payment::STATUS_REFUND)
            ->sum('amount');

        $amountPaid = max(0, round($paid - $refunded, 2));
        $total = (float) $this->total_amount;

        if ($total > 0 && $amountPaid + 0.005 >= $total) {
            $this->forceFill([
                'amount_paid' => $total,
                'status' => self::STATUS_PAID,
                'paid_at' => $this->paid_at ?? now(),
            ])->save();

            return;
        }

        if ($amountPaid > 0) {
            $this->forceFill([
                'amount_paid' => $amountPaid,
                'status' => self::STATUS_PARTIAL,
                'paid_at' => null,
            ])->save();

            return;
        }

        $this->forceFill([
            'amount_paid' => 0,
            'status' => $this->unpaidStatus(),
            'paid_at' => null,
        ])->save();
    }

    /**
     * Warna badge untuk status invoice di tampilan Blade.
     */
    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_PAID => 'live',
            self::STATUS_OVERDUE => 'alert',
            self::STATUS_CANCELLED, self::STATUS_VOID => 'quiet',
            self::STATUS_PARTIAL => 'accent',
            default => 'warn',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_UNPAID => 'Belum Lunas',
            self::STATUS_PAID => 'Lunas',
            self::STATUS_OVERDUE => 'Jatuh Tempo',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_VOID => 'Void',
            self::STATUS_PARTIAL => 'Dibayar Sebagian',
            default => Str::headline($this->status),
        };
    }

    public static function generateInvoiceNumber(): string
    {
        return 'INV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }
}

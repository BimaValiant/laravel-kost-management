<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    public const EVENT_INVOICE_PAID_MANUAL = 'invoice.paid_manual';

    public const EVENT_INVOICE_PAID_MIDTRANS = 'invoice.paid_midtrans';

    public const EVENT_INVOICE_PAYMENT_STARTED = 'invoice.payment_started';

    public const EVENT_INVOICE_PAYMENT_PENDING = 'invoice.payment_pending';

    public const EVENT_INVOICE_PAYMENT_FAILED = 'invoice.payment_failed';

    public const EVENT_INVOICE_PAYMENT_IGNORED = 'invoice.payment_ignored';

    public const EVENT_INVOICE_PAYMENT_DUPLICATE = 'invoice.payment_duplicate';

    public const EVENT_INVOICE_REFUNDED = 'invoice.refunded';

    public const EVENT_INVOICE_CHARGEBACK = 'invoice.chargeback';

    public const EVENT_INVOICE_UPDATED = 'invoice.updated';

    public const EVENT_INVOICE_GENERATED = 'invoice.generated';

    public const EVENT_CONTRACT_CREATED = 'contract.created';

    public const EVENT_CONTRACT_UPDATED = 'contract.updated';

    public const EVENT_CONTRACT_EXTENDED = 'contract.extended';

    public const EVENT_CONTRACT_ENDED = 'contract.ended';

    public const EVENT_BOOKING_CANCELLED = 'booking.cancelled';

    public const EVENT_BOOKING_EXPIRED = 'booking.expired';

    public const EVENT_LABELS = [
        self::EVENT_INVOICE_PAID_MANUAL => 'Tagihan ditandai lunas',
        self::EVENT_INVOICE_PAID_MIDTRANS => 'Pembayaran Midtrans diterima',
        self::EVENT_INVOICE_PAYMENT_STARTED => 'Pembayaran dimulai',
        self::EVENT_INVOICE_PAYMENT_PENDING => 'Pembayaran pending',
        self::EVENT_INVOICE_PAYMENT_FAILED => 'Pembayaran gagal',
        self::EVENT_INVOICE_PAYMENT_IGNORED => 'Pembayaran diabaikan',
        self::EVENT_INVOICE_PAYMENT_DUPLICATE => 'Webhook pembayaran berulang',
        self::EVENT_INVOICE_REFUNDED => 'Pembayaran direfund',
        self::EVENT_INVOICE_CHARGEBACK => 'Pembayaran dibatalkan (chargeback)',
        self::EVENT_INVOICE_UPDATED => 'Tagihan diperbarui',
        self::EVENT_INVOICE_GENERATED => 'Tagihan dibuat',
        self::EVENT_CONTRACT_CREATED => 'Kontrak dibuat',
        self::EVENT_CONTRACT_UPDATED => 'Kontrak diperbarui',
        self::EVENT_CONTRACT_EXTENDED => 'Kontrak diperpanjang',
        self::EVENT_CONTRACT_ENDED => 'Kontrak diakhiri',
        self::EVENT_BOOKING_CANCELLED => 'Booking dibatalkan',
        self::EVENT_BOOKING_EXPIRED => 'Booking kedaluwarsa',
    ];

    public const CATEGORIES = [
        'invoice' => 'Tagihan & pembayaran',
        'contract' => 'Kontrak',
        'booking' => 'Booking',
    ];

    protected $fillable = [
        'user_id',
        'event',
        'description',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function label(): string
    {
        return self::EVENT_LABELS[$this->event] ?? Str::headline(str_replace('.', ' ', $this->event));
    }

    public function tone(): string
    {
        return match (true) {
            str_contains($this->event, 'paid') => 'live',
            str_contains($this->event, 'failed'), str_contains($this->event, 'ignored'),
            str_contains($this->event, 'refunded'), str_contains($this->event, 'chargeback') => 'alert',
            str_contains($this->event, 'pending') => 'warn',
            str_contains($this->event, 'cancelled'), str_contains($this->event, 'expired') => 'warn',
            default => 'quiet',
        };
    }

    public function subjectLabel(): string
    {
        if (! $this->auditable) {
            return '—';
        }

        return match ($this->auditable_type) {
            Invoice::class => $this->auditable->invoice_number,
            Contract::class => 'Kontrak #'.$this->auditable_id,
            default => class_basename($this->auditable_type).' #'.$this->auditable_id,
        };
    }

    /**
     * Return the changed fields with raw values, ready to be formatted by the view.
     *
     * @return array<int, array{key: string, label: string, old: mixed, new: mixed}>
     */
    public function changedFields(): array
    {
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];

        return collect(array_keys($old + $new))
            ->map(fn (string $key) => [
                'key' => $key,
                'label' => Str::headline($key),
                'old' => $old[$key] ?? null,
                'new' => $new[$key] ?? null,
            ])
            ->all();
    }

    public static function formatValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '—';
        }

        return (string) $value;
    }
}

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

    public const EVENT_INVOICE_CANCELLED = 'invoice.cancelled';

    public const EVENT_INVOICE_VOIDED = 'invoice.voided';

    public const EVENT_INVOICE_PAYMENT_RECORDED = 'invoice.payment_recorded';

    public const EVENT_INVOICE_EMAIL_SENT = 'invoice.email_sent';

    public const EVENT_INVOICE_GENERATED = 'invoice.generated';

    public const EVENT_CONTRACT_CREATED = 'contract.created';

    public const EVENT_CONTRACT_UPDATED = 'contract.updated';

    public const EVENT_CONTRACT_EXTENDED = 'contract.extended';

    public const EVENT_CONTRACT_ENDED = 'contract.ended';

    public const EVENT_CONTRACT_MOVED = 'contract.moved';

    public const EVENT_BOOKING_CREATED = 'booking.created';

    public const EVENT_BOOKING_APPROVED = 'booking.approved';

    public const EVENT_BOOKING_CONVERTED = 'booking.converted';

    public const EVENT_BOOKING_REJECTED = 'booking.rejected';

    public const EVENT_BOOKING_CANCELLED = 'booking.cancelled';

    public const EVENT_BOOKING_EXPIRED = 'booking.expired';

    public const EVENT_PROPERTY_CREATED = 'property.created';

    public const EVENT_PROPERTY_UPDATED = 'property.updated';

    public const EVENT_PROPERTY_DELETED = 'property.deleted';

    public const EVENT_ROOM_CREATED = 'room.created';

    public const EVENT_ROOM_UPDATED = 'room.updated';

    public const EVENT_ROOM_STATUS_CHANGED = 'room.status_changed';

    public const EVENT_ROOM_DELETED = 'room.deleted';

    public const EVENT_TENANT_CREATED = 'tenant.created';

    public const EVENT_TENANT_UPDATED = 'tenant.updated';

    public const EVENT_TENANT_DELETED = 'tenant.deleted';

    public const EVENT_TENANT_REQUEST_CREATED = 'tenant_request.created';

    public const EVENT_TENANT_REQUEST_UPDATED = 'tenant_request.updated';

    public const EVENT_EXPENSE_CREATED = 'expense.created';

    public const EVENT_EXPENSE_UPDATED = 'expense.updated';

    public const EVENT_EXPENSE_DELETED = 'expense.deleted';

    public const EVENT_EXPENSE_RECEIPT_UPLOADED = 'expense.receipt_uploaded';

    public const EVENT_COMPLAINT_CREATED = 'complaint.created';

    public const EVENT_COMPLAINT_UPDATED = 'complaint.updated';

    public const EVENT_COMPLAINT_COMMENT_ADDED = 'complaint.comment_added';

    public const EVENT_USER_ROLE_UPDATED = 'user.role_updated';

    public const EVENT_USER_PROPERTY_ACCESS_UPDATED = 'user.property_access_updated';

    public const EVENT_TWO_FACTOR_ENABLED = 'security.two_factor_enabled';

    public const EVENT_TWO_FACTOR_DISABLED = 'security.two_factor_disabled';

    public const EVENT_TWO_FACTOR_RECOVERY_REGENERATED = 'security.two_factor_recovery_regenerated';

    public const EVENT_ROOMS_IMPORTED = 'room.imported';

    public const EVENT_TENANTS_IMPORTED = 'tenant.imported';

    public const EVENT_DATA_EXPORTED = 'data.exported';

    public const EVENT_BACKUP_CREATED = 'system.backup_created';

    public const EVENT_BACKUP_FAILED = 'system.backup_failed';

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
        self::EVENT_INVOICE_CANCELLED => 'Tagihan dibatalkan',
        self::EVENT_INVOICE_VOIDED => 'Tagihan di-void',
        self::EVENT_INVOICE_PAYMENT_RECORDED => 'Pembayaran dicatat',
        self::EVENT_INVOICE_EMAIL_SENT => 'Tagihan dikirim via email',
        self::EVENT_INVOICE_GENERATED => 'Tagihan dibuat',
        self::EVENT_CONTRACT_CREATED => 'Kontrak dibuat',
        self::EVENT_CONTRACT_UPDATED => 'Kontrak diperbarui',
        self::EVENT_CONTRACT_EXTENDED => 'Kontrak diperpanjang',
        self::EVENT_CONTRACT_ENDED => 'Kontrak diakhiri',
        self::EVENT_CONTRACT_MOVED => 'Pindah kamar',
        self::EVENT_BOOKING_CREATED => 'Booking dibuat',
        self::EVENT_BOOKING_APPROVED => 'Booking disetujui',
        self::EVENT_BOOKING_CONVERTED => 'Booking menjadi kontrak',
        self::EVENT_BOOKING_REJECTED => 'Booking ditolak',
        self::EVENT_BOOKING_CANCELLED => 'Booking dibatalkan',
        self::EVENT_BOOKING_EXPIRED => 'Booking kedaluwarsa',
        self::EVENT_PROPERTY_CREATED => 'Properti ditambahkan',
        self::EVENT_PROPERTY_UPDATED => 'Properti diperbarui',
        self::EVENT_PROPERTY_DELETED => 'Properti dihapus',
        self::EVENT_ROOM_CREATED => 'Kamar ditambahkan',
        self::EVENT_ROOM_UPDATED => 'Kamar diperbarui',
        self::EVENT_ROOM_STATUS_CHANGED => 'Status kamar diubah',
        self::EVENT_ROOM_DELETED => 'Kamar dihapus',
        self::EVENT_TENANT_CREATED => 'Penghuni ditambahkan',
        self::EVENT_TENANT_UPDATED => 'Penghuni diperbarui',
        self::EVENT_TENANT_DELETED => 'Penghuni dihapus',
        self::EVENT_TENANT_REQUEST_CREATED => 'Permintaan penghuni dibuat',
        self::EVENT_TENANT_REQUEST_UPDATED => 'Permintaan penghuni diproses',
        self::EVENT_EXPENSE_CREATED => 'Pengeluaran dicatat',
        self::EVENT_EXPENSE_UPDATED => 'Pengeluaran diperbarui',
        self::EVENT_EXPENSE_DELETED => 'Pengeluaran dihapus',
        self::EVENT_EXPENSE_RECEIPT_UPLOADED => 'Bukti pengeluaran diunggah',
        self::EVENT_COMPLAINT_CREATED => 'Komplain dibuat',
        self::EVENT_COMPLAINT_UPDATED => 'Komplain diperbarui',
        self::EVENT_COMPLAINT_COMMENT_ADDED => 'Komentar komplain ditambahkan',
        self::EVENT_USER_ROLE_UPDATED => 'Role pengguna diubah',
        self::EVENT_USER_PROPERTY_ACCESS_UPDATED => 'Akses properti pengguna diubah',
        self::EVENT_TWO_FACTOR_ENABLED => '2FA diaktifkan',
        self::EVENT_TWO_FACTOR_DISABLED => '2FA dinonaktifkan',
        self::EVENT_TWO_FACTOR_RECOVERY_REGENERATED => 'Kode pemulihan 2FA dibuat ulang',
        self::EVENT_ROOMS_IMPORTED => 'Data kamar diimpor',
        self::EVENT_TENANTS_IMPORTED => 'Data penghuni diimpor',
        self::EVENT_DATA_EXPORTED => 'Data diekspor',
        self::EVENT_BACKUP_CREATED => 'Backup database dibuat',
        self::EVENT_BACKUP_FAILED => 'Backup database gagal',
    ];

    public const CATEGORIES = [
        'invoice' => 'Tagihan & pembayaran',
        'contract' => 'Kontrak',
        'booking' => 'Booking',
        'property' => 'Properti',
        'room' => 'Kamar',
        'tenant' => 'Penghuni',
        'tenant_request' => 'Permintaan penghuni',
        'expense' => 'Pengeluaran',
        'complaint' => 'Komplain',
        'user' => 'Pengguna & akses',
        'security' => 'Keamanan',
        'data' => 'Impor & ekspor',
        'system' => 'Sistem',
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
            str_contains($this->event, 'deleted'), str_contains($this->event, 'rejected'),
            str_contains($this->event, 'failed'), str_contains($this->event, 'ignored'),
            str_contains($this->event, 'refunded'), str_contains($this->event, 'chargeback') => 'alert',
            str_contains($this->event, 'paid'), str_contains($this->event, 'created'),
            str_contains($this->event, 'approved'), str_contains($this->event, 'converted'),
            str_contains($this->event, 'moved') => 'live',
            str_contains($this->event, 'pending') => 'warn',
            str_contains($this->event, 'cancelled'), str_contains($this->event, 'expired'),
            str_contains($this->event, 'status_changed') => 'warn',
            default => 'quiet',
        };
    }

    public function subjectLabel(): string
    {
        $old = $this->old_values ?? [];

        if (! $this->auditable) {
            return match ($this->auditable_type) {
                Property::class => $old['name'] ?? 'Properti #'.$this->auditable_id,
                Room::class => isset($old['room_number']) ? 'Kamar '.$old['room_number'] : 'Kamar #'.$this->auditable_id,
                Expense::class => $old['title'] ?? 'Pengeluaran #'.$this->auditable_id,
                User::class => $old['name'] ?? 'Penghuni #'.$this->auditable_id,
                Complaint::class => $old['title'] ?? 'Komplain #'.$this->auditable_id,
                Booking::class => isset($old['name'])
                    ? 'Booking #'.$this->auditable_id.' - '.$old['name']
                    : 'Booking #'.$this->auditable_id,
                default => '—',
            };
        }

        return match ($this->auditable_type) {
            Invoice::class => $this->auditable->invoice_number,
            Contract::class => 'Kontrak #'.$this->auditable_id,
            Property::class => $this->auditable->name,
            Room::class => 'Kamar '.$this->auditable->room_number,
            Expense::class => $this->auditable->title,
            Booking::class => 'Booking #'.$this->auditable_id.' - '.$this->auditable->name,
            User::class => $this->auditable->name,
            Complaint::class => $this->auditable->title,
            default => class_basename($this->auditable_type).' #'.$this->auditable_id,
        };
    }

    public function subjectUrl(): ?string
    {
        if (! $this->auditable) {
            return null;
        }

        return match ($this->auditable_type) {
            Invoice::class => route('admin.invoices.history', $this->auditable),
            Contract::class => route('admin.contracts.edit', $this->auditable),
            Property::class => route('admin.properties.edit', $this->auditable),
            Room::class => route('admin.rooms.edit', $this->auditable),
            Expense::class => route('admin.expenses.edit', $this->auditable),
            User::class => route('admin.tenants.show', $this->auditable),
            Complaint::class => route('admin.complaints.edit', $this->auditable),
            default => null,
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

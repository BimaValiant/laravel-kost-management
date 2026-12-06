<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Contract extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ENDED,
    ];

    protected $fillable = [
        'user_id',
        'room_id',
        'booking_id',
        'rent_amount',
        'monthly_rent',
        'start_date',
        'end_date',
        'due_day',
        'ktp_photo_path',
        'emergency_contact',
        'status',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'due_day' => 'integer',
        'rent_amount' => 'decimal:2',
        'monthly_rent' => 'decimal:2',
    ];

    /**
     * Alasan opsional yang dipakai saat model mencatat riwayat perubahan harga.
     */
    public ?string $priceChangeReason = null;

    /**
     * Tanggal efektif opsional untuk riwayat perubahan harga.
     */
    public ?Carbon $priceChangeEffectiveDate = null;

    protected static function booted(): void
    {
        // Lock the rent price to the room price at the moment the contract is
        // created. Later changes to the room price must not alter this contract.
        static::creating(function (Contract $contract) {
            if ($contract->monthly_rent === null) {
                $contract->monthly_rent = $contract->rent_amount
                    ?? ($contract->room_id ? Room::find($contract->room_id)?->price_monthly : null);
            }

            if ($contract->rent_amount === null) {
                $contract->rent_amount = $contract->monthly_rent;
            }
        });

        // monthly_rent adalah nama kanonis, sedangkan rent_amount dipertahankan
        // untuk kompatibilitas. Sinkronkan keduanya sebelum menyimpan.
        static::saving(function (Contract $contract) {
            if ($contract->isDirty('monthly_rent') || $contract->rent_amount === null) {
                $contract->rent_amount = $contract->monthly_rent;
            } elseif ($contract->isDirty('rent_amount')) {
                $contract->monthly_rent = $contract->rent_amount;
            }
        });

        // Catat setiap perubahan harga sewa sebagai riwayat yang tidak dapat
        // hilang saat kontrak diperbarui.
        static::updated(function (Contract $contract) {
            if (! $contract->wasChanged('monthly_rent')) {
                return;
            }

            $old = (float) $contract->getOriginal('monthly_rent');
            $new = (float) $contract->monthly_rent;

            if (abs($old - $new) < 0.005) {
                return;
            }

            ContractPriceHistory::create([
                'contract_id' => $contract->id,
                'old_rent' => $old,
                'new_rent' => $new,
                'changed_by' => auth()->id(),
                'reason' => $contract->priceChangeReason ?: 'Perubahan harga sewa',
                'effective_date' => $contract->priceChangeEffectiveDate?->toDateString(),
            ]);
        });

        // Only remove the KTP once the contract row is gone, so a delete that
        // is rejected by a database constraint keeps its file intact.
        static::deleted(function (Contract $contract) {
            if ($contract->ktp_photo_path) {
                Storage::disk('local')->delete($contract->ktp_photo_path);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function priceHistories(): HasMany
    {
        return $this->hasMany(ContractPriceHistory::class)->latest();
    }

    public function tenantRequests(): HasMany
    {
        return $this->hasMany(TenantRequest::class)->latest();
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Harga sewa bulanan yang dipakai untuk tagihan baru.
     */
    public function rent(): float
    {
        return (float) ($this->monthly_rent ?? $this->rent_amount);
    }
}

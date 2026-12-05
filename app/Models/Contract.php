<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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
        'rent_amount',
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
    ];

    protected static function booted(): void
    {
        // Lock the rent price to the room price at the moment the contract is
        // created. Later changes to the room price must not alter this contract.
        static::creating(function (Contract $contract) {
            if ($contract->rent_amount === null && $contract->room_id) {
                $contract->rent_amount = Room::find($contract->room_id)?->price_monthly;
            }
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

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}

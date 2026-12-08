<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantRequest extends Model
{
    use HasFactory;

    public const TYPE_EXTENSION = 'extension';

    public const TYPE_MOVE = 'move';

    public const TYPES = [
        self::TYPE_EXTENSION,
        self::TYPE_MOVE,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'user_id',
        'contract_id',
        'new_contract_id',
        'type',
        'status',
        'duration_months',
        'requested_end_date',
        'preferred_room_id',
        'reason',
        'admin_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'requested_end_date' => 'date',
        'reviewed_at' => 'datetime',
        'duration_months' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * Kontrak baru yang dibuat saat permintaan pindah kamar disetujui.
     */
    public function newContract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'new_contract_id');
    }

    public function preferredRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'preferred_room_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isExtension(): bool
    {
        return $this->type === self::TYPE_EXTENSION;
    }

    public function isMove(): bool
    {
        return $this->type === self::TYPE_MOVE;
    }

    /**
     * Permintaan pindah yang sudah dieksekusi dan memiliki kontrak baru.
     */
    public function hasExecutedMove(): bool
    {
        return $this->isMove() && $this->new_contract_id !== null;
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_EXTENSION => 'Perpanjangan sewa',
            self::TYPE_MOVE => 'Pindah kamar',
            default => ucfirst($this->type),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED => 'Ditolak',
            default => ucfirst($this->status),
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'live',
            self::STATUS_REJECTED => 'alert',
            default => 'warn',
        };
    }
}

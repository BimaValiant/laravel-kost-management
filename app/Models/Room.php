<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_BOOKED = 'booked';

    public const STATUS_MAINTENANCE = 'maintenance';

    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_OCCUPIED,
        self::STATUS_BOOKED,
        self::STATUS_MAINTENANCE,
    ];

    public const FACILITY_OPTIONS = [
        'AC',
        'WiFi',
        'Kamar Mandi Dalam',
        'Kamar Mandi Luar',
        'Lemari',
        'Kasur',
        'TV',
        'Kipas',
        'Meja Belajar',
        'Dapur',
    ];

    protected $fillable = [
        'property_id',
        'room_number',
        'type',
        'price_monthly',
        'facilities',
        'status',
        'photo_path',
    ];

    protected $casts = [
        'facilities' => 'array',
        'price_monthly' => 'decimal:2',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(RoomPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return list<string>
     */
    public function allPhotoPaths(): array
    {
        $paths = $this->photo_path ? [$this->photo_path] : [];

        foreach ($this->photos as $photo) {
            if ($photo->path && ! in_array($photo->path, $paths, true)) {
                $paths[] = $photo->path;
            }
        }

        return $paths;
    }

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_AVAILABLE;
    }
}

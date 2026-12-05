<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Room extends Model
{
    use HasFactory;

    /**
     * Paths captured before deletion so files can be removed once the row is
     * actually gone (the related rows are removed by a database cascade).
     *
     * @var list<string>
     */
    protected array $publicPhotosToDelete = [];

    /**
     * @var list<string>
     */
    protected array $localPhotosToDelete = [];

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

    protected static function booted(): void
    {
        // Room photos are removed by the database cascade, which does not fire
        // model events. Capture every path first, then delete the files only
        // after the room row has been deleted successfully.
        static::deleting(function (Room $room) {
            $room->publicPhotosToDelete = $room->allPhotoPaths();

            $room->localPhotosToDelete = $room->complaints()
                ->whereNotNull('photo_path')
                ->pluck('photo_path')
                ->all();
        });

        static::deleted(function (Room $room) {
            if ($room->publicPhotosToDelete !== []) {
                Storage::disk('public')->delete($room->publicPhotosToDelete);
            }

            if ($room->localPhotosToDelete !== []) {
                Storage::disk('local')->delete($room->localPhotosToDelete);
            }
        });
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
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

    public function hasOpenBookings(): bool
    {
        return $this->bookings()
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_APPROVED])
            ->exists();
    }
}

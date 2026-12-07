<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_OWNER = 'owner';

    public const ROLE_STAFF = 'staff';

    public const ROLE_TENANT = 'tenant';

    /** Roles that can open the admin area. */
    public const ADMIN_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_OWNER,
        self::ROLE_STAFF,
    ];

    /** Roles that may change data (owner is read-only). */
    public const MANAGER_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_STAFF,
    ];

    public const ROLE_LABELS = [
        self::ROLE_ADMIN => 'Administrator',
        self::ROLE_OWNER => 'Owner',
        self::ROLE_STAFF => 'Staff',
        self::ROLE_TENANT => 'Penghuni',
    ];

    /**
     * Cached property ids for owner/staff accounts. Null means "all".
     *
     * @var list<int>|null
     */
    protected ?array $accessiblePropertyIdsCache = null;

    /**
     * Private file paths captured before deletion. Related contracts and
     * complaints are removed by database cascades, which do not fire model
     * events for the child rows.
     *
     * @var list<string>
     */
    protected array $localPhotosToDelete = [];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            $paths = $user->complaints()
                ->whereNotNull('photo_path')
                ->pluck('photo_path')
                ->all();

            $paths = array_merge($paths, $user->contracts()
                ->whereNotNull('ktp_photo_path')
                ->pluck('ktp_photo_path')
                ->all());

            $user->localPhotosToDelete = array_values(array_unique(array_filter($paths)));
        });

        static::deleted(function (User $user) {
            if ($user->localPhotosToDelete !== []) {
                Storage::disk('local')->delete($user->localPhotosToDelete);
            }
        });
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Properties explicitly assigned to an owner/staff account.
     */
    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class)->withTimestamps();
    }

    public function activeContract()
    {
        return $this->hasOne(Contract::class)->where('status', Contract::STATUS_ACTIVE)->latestOfMany('start_date');
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function tenantRequests(): HasMany
    {
        return $this->hasMany(TenantRequest::class)->latest();
    }

    public function complaintComments(): HasMany
    {
        return $this->hasMany(ComplaintComment::class);
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    public function isOwner(): bool
    {
        return $this->hasRole(self::ROLE_OWNER);
    }

    public function isStaff(): bool
    {
        return $this->hasRole(self::ROLE_STAFF);
    }

    public function isTenant(): bool
    {
        return $this->hasRole(self::ROLE_TENANT);
    }

    public function canAccessAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    /**
     * Owners are read-only; admin and staff can change operational data.
     */
    public function canManage(): bool
    {
        return in_array($this->role, self::MANAGER_ROLES, true);
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? ucfirst((string) $this->role);
    }

    /**
     * Null means unrestricted (admin). An empty array means no property access.
     *
     * @return list<int>|null
     */
    public function accessiblePropertyIds(): ?array
    {
        if ($this->isAdmin()) {
            return null;
        }

        if ($this->accessiblePropertyIdsCache === null) {
            $this->accessiblePropertyIdsCache = $this->properties()
                ->pluck('properties.id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $this->accessiblePropertyIdsCache;
    }

    public function canAccessProperty(Property|int|null $property): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $propertyId = $property instanceof Property ? $property->getKey() : $property;

        if (! $propertyId) {
            return false;
        }

        return in_array((int) $propertyId, $this->accessiblePropertyIds() ?? [], true);
    }

    /**
     * A second factor is mandatory for administrator accounts and optional
     * (but supported) for owner/staff accounts.
     */
    public function twoFactorRequired(): bool
    {
        return $this->isAdmin();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    public function needsTwoFactorSetup(): bool
    {
        return $this->twoFactorRequired() && ! $this->hasTwoFactorEnabled();
    }
}

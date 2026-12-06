<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_TENANT = 'tenant';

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

    public function isTenant(): bool
    {
        return $this->hasRole(self::ROLE_TENANT);
    }
}

<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'business_id', 'role', 'status'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_OWNER = 'owner';

    public const ROLE_SHOP_ADMIN = 'shop_admin';

    public const ROLE_LOCATION_MANAGER = 'location_manager';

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

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Locations this user is restricted to — only meaningful for
     * `ROLE_LOCATION_MANAGER`; owners and shop admins ignore this and see
     * every location in the business (see `canAccessLocation()`).
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isShopAdmin(): bool
    {
        return $this->role === self::ROLE_SHOP_ADMIN;
    }

    public function isLocationManager(): bool
    {
        return $this->role === self::ROLE_LOCATION_MANAGER;
    }

    /**
     * Owners and shop admins see every location in the business; a
     * location manager only sees the location(s) they're assigned to.
     */
    public function canAccessLocation(Location $location): bool
    {
        if ($this->isOwner() || $this->isShopAdmin()) {
            return true;
        }

        return $this->locations->contains('id', $location->id);
    }
}

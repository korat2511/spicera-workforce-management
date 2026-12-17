<?php

namespace App\Models;

use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    /**
     * Sentinel `location_id` filter value meaning "staff assigned to 2+
     * locations" — never collides with a real id, since those are
     * auto-increment starting at 1.
     */
    public const MULTI_FILTER_ID = -1;

    protected $fillable = [
        'business_id',
        'name',
        'street_address',
        'suburb',
        'state',
        'postcode',
        'status',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function kioskDevices(): HasMany
    {
        return $this->hasMany(KioskDevice::class);
    }
}

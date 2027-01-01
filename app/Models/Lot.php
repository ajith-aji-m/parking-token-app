<?php

namespace App\Models;

use App\Enums\Role;
use App\Services\OrganisationCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A branch / parking spot run by an organisation. */
class Lot extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'address', 'capacity', 'timezone', 'token_prefix',
        'open_ticket_hours', 'auto_print', 'upi_id', 'active',
    ];

    protected $hidden = ['ticket_key'];

    protected static function booted(): void
    {
        static::creating(fn (Lot $lot) => $lot->ticket_key ??= bin2hex(random_bytes(16)));
        static::saved(fn (Lot $lot) => OrganisationCache::forget($lot->organisation_id));
        static::deleted(fn (Lot $lot) => OrganisationCache::forget($lot->organisation_id));
    }

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'open_ticket_hours' => 'integer',
            'auto_print' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function attendants(): HasMany
    {
        return $this->hasMany(User::class)->where('role', Role::Attendant->value);
    }

    public function vehicleTypes(): HasMany
    {
        return $this->hasMany(VehicleType::class)->orderBy('sort_order')->orderBy('id');
    }

    public function rateRules(): HasMany
    {
        return $this->hasMany(RateRule::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }
}

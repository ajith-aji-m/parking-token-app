<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VehicleType extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'sort_order', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** Types the gate offers for new entries. */
    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    public function rateRules(): HasMany
    {
        return $this->hasMany(RateRule::class);
    }

    /** The rule in force now (latest valid_from that has started). */
    public function currentRateRule(): HasOne
    {
        return $this->hasOne(RateRule::class)->ofMany(
            ['valid_from' => 'max', 'id' => 'max'],
            fn ($q) => $q->where('valid_from', '<=', now()),
        );
    }
}

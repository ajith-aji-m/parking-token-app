<?php

namespace App\Models;

use App\Enums\RuleType;
use App\Services\OrganisationCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'lot_id', 'vehicle_type_id', 'rule_type', 'first_minutes', 'first_fee', 'per_hour_fee',
        'daily_cap', 'day_fee', 'grace_minutes', 'valid_from', 'created_by_user_id',
    ];

    protected static function booted(): void
    {
        // Looked up without loading the relation, which would end up in the audit log.
        $forget = fn (RateRule $rule) => OrganisationCache::forget(Lot::whereKey($rule->lot_id)->value('organisation_id'));
        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return [
            'rule_type' => RuleType::class,
            'first_minutes' => 'integer',
            'first_fee' => 'decimal:2',
            'per_hour_fee' => 'decimal:2',
            'daily_cap' => 'decimal:2',
            'day_fee' => 'decimal:2',
            'grace_minutes' => 'integer',
            'valid_from' => 'datetime',
        ];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class);
    }
}

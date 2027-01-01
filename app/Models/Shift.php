<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'lot_id', 'started_at', 'ended_at', 'cash_expected', 'cash_handed_over',
        'upi_total', 'difference', 'checked_by_user_id', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'checked_at' => 'datetime',
            'cash_expected' => 'decimal:2',
            'cash_handed_over' => 'decimal:2',
            'upi_total' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    /** Started and not ended yet. */
    public function scopeOpen($query)
    {
        return $query->whereNull('ended_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}

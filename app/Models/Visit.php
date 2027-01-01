<?php

namespace App\Models;

use App\Enums\VisitStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'id', 'lot_id', 'plate', 'plate_raw', 'vehicle_type_id', 'token_no', 'qr_code', 'device_id',
        'entry_at', 'entry_user_id', 'entry_photo_path', 'exit_at', 'exit_user_id', 'minutes', 'fee',
        'status', 'closed_at', 'closed_by_user_id', 'close_reason', 'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'entry_at' => 'datetime',
            'exit_at' => 'datetime',
            'closed_at' => 'datetime',
            'synced_at' => 'datetime',
            'minutes' => 'integer',
            'fee' => 'decimal:2',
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

    public function entryUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entry_user_id');
    }

    public function exitUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exit_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeInside($query)
    {
        return $query->where('status', VisitStatus::Inside->value);
    }
}

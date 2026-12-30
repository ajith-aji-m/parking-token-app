<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendantSession extends Model
{
    protected $fillable = ['user_id', 'lot_id', 'device_id', 'login_at', 'logout_at'];

    protected function casts(): array
    {
        return ['login_at' => 'datetime', 'logout_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Organisation extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'phone'];

    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function visits(): HasManyThrough
    {
        return $this->hasManyThrough(Visit::class, Lot::class);
    }
}

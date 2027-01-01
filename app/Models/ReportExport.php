<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A report file made on the queue, kept for a week. */
class ReportExport extends Model
{
    use HasUuids, Prunable;

    public const KEEP_DAYS = 7;

    protected $fillable = ['organisation_id', 'user_id', 'lot_id', 'format', 'by', 'from', 'to', 'status'];

    protected function casts(): array
    {
        return ['from' => 'date:Y-m-d', 'to' => 'date:Y-m-d'];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    /** Where the file is on the private disk. */
    public function path(): string
    {
        return "report-exports/{$this->id}.{$this->format}";
    }

    /** What the downloaded file is called. */
    public function fileName(): string
    {
        return "parking-report-{$this->from->format('Y-m-d')}-to-{$this->to->format('Y-m-d')}.{$this->format}";
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    protected function pruning(): void
    {
        Storage::disk('local')->delete($this->path());
    }
}

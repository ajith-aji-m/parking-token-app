<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Services\ReportFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class MakeReportExport implements ShouldQueue
{
    use Queueable;

    /** Less than the queue's retry_after (90 s), so a slow export never runs twice at once. */
    public int $timeout = 80;

    public int $tries = 1;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public ReportExport $export)
    {
        $this->afterCommit();
    }

    public function handle(ReportFile $file): void
    {
        $file->make($this->export);
        $this->export->update(['status' => 'ready']);
    }

    public function failed(?Throwable $e): void
    {
        $this->export->update(['status' => 'failed']);
    }
}

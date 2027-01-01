<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\ReportRequest;
use App\Jobs\MakeReportExport;
use App\Models\ReportExport;
use App\Services\AuditLogger;
use App\Services\ReportRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends AdminController
{
    /** Start making a file on the queue. */
    public function store(ReportRequest $request, AuditLogger $audit): RedirectResponse
    {
        $format = $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]])['format'];
        $data = $request->validated();
        $lot = isset($data['branch']) ? $this->organisation($request)->lots()->findOrFail($data['branch'], ['id', 'timezone']) : null;
        $range = ReportRange::make($data['by'] ?? 'day', $lot->timezone ?? self::DEFAULT_TIMEZONE, $data['from'] ?? null, $data['to'] ?? null);

        $export = ReportExport::create([
            'organisation_id' => $request->user()->organisation_id,
            'user_id' => $request->user()->id,
            'lot_id' => $lot?->id,
            'format' => $format,
            'by' => $range->by,
            'from' => $range->from(),
            'to' => $range->to(),
            'status' => 'pending',
        ]);
        $audit->log($request->user(), 'report.exported', $export, 'format', null, $format);
        MakeReportExport::dispatch($export);

        return back();
    }

    public function download(Request $request, ReportExport $export): StreamedResponse
    {
        abort_unless($export->organisation_id === $request->user()->organisation_id && $export->status === 'ready', 404);
        abort_unless(Storage::disk('local')->exists($export->path()), 404);

        return Storage::disk('local')->download($export->path(), $export->fileName());
    }
}

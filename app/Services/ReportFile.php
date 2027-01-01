<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Models\Payment;
use App\Models\ReportExport;
use Dompdf\Dompdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Writes the Reports page to an Excel or PDF file. The Excel file also lists every payment. */
class ReportFile
{
    private const MAX_LONG_STAYS = 500;

    private const METHODS = [PaymentMethod::Cash->value => 'Cash', PaymentMethod::Upi->value => 'GPay / UPI', PaymentMethod::Online->value => 'Online'];

    private const STATUSES = [VisitStatus::Inside->value => 'Inside', VisitStatus::Exited->value => 'Exited', VisitStatus::ClosedNoExit->value => 'Closed, no exit'];

    public function __construct(private PaymentReport $payments, private StayReport $stays) {}

    public function make(ReportExport $export): void
    {
        $lots = $export->organisation->lots()->when($export->lot_id, fn ($q) => $q->whereKey($export->lot_id))->orderBy('name')->get(['id', 'name', 'timezone']);
        $lotIds = $lots->pluck('id');
        $timezone = $export->lot_id ? $lots->first()->timezone : 'Asia/Kolkata';
        $range = ReportRange::make($export->by, $timezone, $export->from->format('Y-m-d'), $export->to->format('Y-m-d'));

        $rows = $this->payments->totals($lotIds, $range->first, $range->end, $range->by);
        $report = [
            'business' => $export->organisation->name,
            'branch' => $export->lot_id ? $lots->first()->name : 'All branches',
            'range' => $range,
            'rows' => $rows,
            'branches' => $rows->groupBy('branch_id')->map(fn (Collection $r) => [
                'branch' => $r->first()->branch,
                'payments' => $r->sum('payments'),
                'cash' => (float) $r->sum('cash'),
                'upi' => (float) $r->sum('upi'),
                'total' => (float) $r->sum('total'),
            ])->sortBy('branch')->values(),
            'hours' => $this->stays->entriesByHour($lotIds, $range->first, $range->end),
            'longStays' => collect($this->stays->longStays($lotIds, $range->first, $range->end, self::MAX_LONG_STAYS, 1)->items()),
            'statuses' => self::STATUSES,
            'madeAt' => now($timezone),
        ];

        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($export->path()));
        if ($export->format === 'pdf') {
            $disk->put($export->path(), $this->pdf($report));
        } else {
            $this->excel($disk->path($export->path()), $report, $lotIds);
        }
    }

    private function pdf(array $report): string
    {
        // Its bundled DejaVu font has the rupee sign. Nothing is loaded from the network.
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
        $pdf->loadHtml(view('reports.pdf', $report)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $pdf->getCanvas()->page_text(500, 810, 'Page {PAGE_NUM} of {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]);

        return $pdf->output();
    }

    private function excel(string $path, array $report, Collection $lotIds): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $by = $report['range']->by === 'month' ? 'Month' : 'Day';

        $this->sheet($writer, 'Totals', [14, 28, 12, 14, 16, 14], [$by, 'Branch', 'Payments', 'Cash', 'UPI and online', 'Total'],
            $report['rows']->map(fn ($r) => [$r->period, $r->branch, $r->payments, (float) $r->cash, (float) $r->upi, (float) $r->total]), first: true);

        $this->sheet($writer, 'By branch', [28, 12, 14, 16, 14], ['Branch', 'Payments', 'Cash', 'UPI and online', 'Total'],
            $report['branches']->map(fn (array $b) => array_values($b)));

        $this->sheet($writer, 'Busiest hours', [16, 14], ['Hour', 'Came in'],
            collect($report['hours'])->map(fn (int $n, int $h) => [sprintf('%02d:00', $h), $n]));

        $this->sheet($writer, 'Long stays', [16, 14, 28, 20, 18, 14, 14, 12], ['Plate', 'Type', 'Branch', 'Time in', 'Status', 'Stayed (h)', 'Limit (h)', 'Fee'],
            $report['longStays']->map(fn (array $v) => [
                $v['plate'], $v['vehicle_type'], $v['branch'], $this->localTime($v['entry_at'], $v['timezone']), self::STATUSES[$v['status']->value],
                round($v['minutes'] / 60, 1), $v['open_ticket_hours'], $v['fee'] === null ? '' : (float) $v['fee'],
            ]));

        $this->sheet($writer, 'Payments', [20, 16, 28, 14, 14, 22, 20], ['Paid at', 'Plate', 'Branch', 'Amount', 'Paid by', 'Attendant', 'Reference'],
            $this->allPayments($lotIds, $report['range']));

        $writer->close();
    }

    /** Read in chunks, so months of payments don't have to fit in memory. */
    private function allPayments(Collection $lotIds, ReportRange $range): iterable
    {
        return Payment::whereIn('lot_id', $lotIds)
            ->where('paid_at', '>=', $range->first->copy()->utc())->where('paid_at', '<', $range->end->copy()->utc())
            ->with(['visit:id,plate', 'lot:id,name,timezone', 'user:id,name'])
            ->select(['id', 'visit_id', 'lot_id', 'user_id', 'amount', 'method', 'ref_no', 'paid_at'])
            ->orderBy('paid_at')->orderBy('id')->lazy(1000)
            ->map(fn (Payment $p) => [
                $this->localTime($p->paid_at, $p->lot->timezone), $p->visit->plate, $p->lot->name, (float) $p->amount,
                self::METHODS[$p->method->value], $p->user->name ?? '', $p->ref_no ?? '',
            ]);
    }

    /**
     * @param  list<int>  $widths
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float>>  $rows
     */
    private function sheet(Writer $writer, string $name, array $widths, array $headings, iterable $rows, bool $first = false): void
    {
        $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        foreach ($widths as $i => $width) {
            $sheet->setColumnWidth($width, $i + 1);
        }

        $bold = (new Style)->setFontBold();
        $writer->addRow(new Row(array_map(fn (string $h) => new Cell\StringCell($h, $bold), $headings)));
        foreach ($rows as $row) {
            // Text stays text: a name that starts with "=" must not run as a formula.
            $writer->addRow(new Row(array_map(
                fn (string|int|float $v) => is_string($v) ? new Cell\StringCell($v, null) : new Cell\NumericCell($v, null),
                array_values($row),
            )));
        }
    }

    private function localTime(Carbon $at, string $timezone): string
    {
        return $at->copy()->tz($timezone)->format('Y-m-d H:i');
    }
}

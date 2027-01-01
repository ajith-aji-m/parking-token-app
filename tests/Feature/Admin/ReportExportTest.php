<?php

namespace Tests\Feature\Admin;

use App\Jobs\MakeReportExport;
use App\Models\Lot;
use App\Models\Payment;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\ReportFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use RuntimeException;

class ReportExportTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2027-03-20 12:00', 'Asia/Kolkata'));
        $this->actingAs($this->admin);

        $type = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        $visit = Visit::create([
            'lot_id' => $this->lot->id, 'plate' => 'TN09AB1234', 'vehicle_type_id' => $type->id, 'token_no' => 'A-1',
            'entry_at' => now()->subHours(20), 'exit_at' => now()->subHour(), 'status' => 'exited', 'fee' => 1150.5,
        ]);
        Payment::create([
            'visit_id' => $visit->id, 'lot_id' => $this->lot->id, 'amount' => 1150.5, 'method' => 'cash', 'paid_at' => now()->subHour(),
            'user_id' => User::factory()->attendant($this->lot)->create(['name' => '=HYPERLINK("http://x")'])->id,
        ]);
    }

    /** @return array<string, list<list<mixed>>> rows by sheet name */
    private function read(ReportExport $export): array
    {
        $reader = new Reader;
        $reader->open(Storage::disk('local')->path($export->path()));
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    public function test_an_excel_file_is_made_on_the_queue_and_downloaded(): void
    {
        Queue::fake();
        $this->from('/reports')->post('/reports/exports', ['format' => 'xlsx', 'by' => 'day', 'from' => '2027-03-19', 'to' => '2027-03-20'])->assertRedirect('/reports');
        $export = ReportExport::sole();
        $this->get('/reports')->assertInertia(fn ($page) => $page->has('exports', 1)->where('exports.0.status', 'pending')->where('exports.0.from', '2027-03-19'));
        $this->get("/reports/exports/{$export->id}")->assertNotFound();

        Queue::assertPushed(MakeReportExport::class, fn ($job) => $job->export->is($export));
        (new MakeReportExport($export))->handle(app(ReportFile::class));

        $this->get("/reports/exports/{$export->id}")->assertOk()->assertDownload('parking-report-2027-03-19-to-2027-03-20.xlsx');
        $sheets = $this->read($export);
        $this->assertSame(['Totals', 'By branch', 'Busiest hours', 'Long stays', 'Payments'], array_keys($sheets));
        $this->assertSame(['2027-03-20', 'Central Station Lot', 1, 1150.5, 0, 1150.5], $sheets['Totals'][1]);
        $this->assertSame(['16:00', 1], $sheets['Busiest hours'][17]);
        $this->assertSame(['TN09AB1234', 'Car', 'Central Station Lot', '2027-03-19 16:00', 'Exited', 19, 12, 1150.5], $sheets['Long stays'][1]);
        $this->assertSame(['2027-03-20 11:00', 'TN09AB1234', 'Central Station Lot', 1150.5, 'Cash', '=HYPERLINK("http://x")'], array_slice($sheets['Payments'][1], 0, 6));
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported', 'subject_id' => $export->id]);

        // The name is stored as text, so Excel doesn't run it.
        $xml = file_get_contents('zip://'.Storage::disk('local')->path($export->path()).'#xl/worksheets/sheet5.xml');
        $this->assertStringNotContainsString('<f>', $xml);
    }

    public function test_a_pdf_is_made(): void
    {
        $this->post('/reports/exports', ['format' => 'pdf', 'by' => 'month', 'branch' => $this->lot->id])->assertRedirect();
        $export = ReportExport::sole();

        $this->assertSame('ready', $export->status); // tests run the queue at once
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($export->path()));
        $this->get("/reports/exports/{$export->id}")->assertDownload('parking-report-2026-04-01-to-2027-03-31.pdf');
    }

    public function test_exports_stay_inside_the_organisation(): void
    {
        $this->post('/reports/exports', ['format' => 'xlsx', 'branch' => Lot::factory()->create()->id])->assertNotFound();
        $this->post('/reports/exports', ['format' => 'exe'])->assertSessionHasErrors('format');

        $this->post('/reports/exports', ['format' => 'xlsx']);
        $this->actingAs(User::factory()->create())->get('/reports/exports/'.ReportExport::sole()->id)->assertNotFound();
    }

    public function test_a_failed_export_says_so_and_old_ones_are_removed(): void
    {
        $this->post('/reports/exports', ['format' => 'xlsx']);
        $export = ReportExport::sole();
        (new MakeReportExport($export))->failed(new RuntimeException('disk full'));
        $this->get('/reports')->assertInertia(fn ($page) => $page->where('exports.0.status', 'failed'));

        $this->travel(6)->days();
        $this->artisan('model:prune')->assertSuccessful();
        Storage::disk('local')->assertExists($export->path());
        $this->travel(2)->days();
        $this->artisan('model:prune')->assertSuccessful();
        Storage::disk('local')->assertMissing($export->path());
        $this->assertDatabaseCount('report_exports', 0);
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Models\Visit;
use App\Services\ShiftService;
use App\Services\VisitService;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;

/** No page may run more queries because the business has more branches, staff or vehicles (N+1). */
class QueryCountTest extends AdminTestCase
{
    /** Every admin page and owner screen: route name => query string. */
    private const PAGES = [
        'dashboard' => '',
        'visits.inside' => '',
        'visits.history' => '',
        'visits.show' => '',
        'branches.index' => '',
        'branches.show' => '',
        'branches.create' => '',
        'branches.edit' => '',
        'attendants.index' => '',
        'attendants.create' => '',
        'attendants.edit' => '',
        'attendants.activity' => '',
        'payments.index' => '',
        'audit.index' => '',
        'reports.index' => '',
        'shifts.index' => '',
        'rates.index' => 'hours=5&minutes=0',
        'business.edit' => '',
        'api.owner.today' => '',
        'api.owner.inside' => '',
        'api.owner.history' => '',
        'api.owner.attendants' => '',
    ];

    /** Not lists: a file download. */
    private const SKIPPED = ['reports.exports.download'];

    private Visit $visit;

    private User $attendant;

    public static function pages(): array
    {
        return collect(self::PAGES)->map(fn ($query, $name) => [$name, $query])->all();
    }

    #[DataProvider('pages')]
    public function test_more_data_does_not_mean_more_queries(string $name, string $query): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        $this->grow();
        $url = $this->url($name).($query ? "?{$query}" : '');
        str_starts_with($name, 'api.') ? Sanctum::actingAs($this->admin, ['owner']) : $this->actingAs($this->admin);

        $this->queries($url); // the first request also loads the admin's organisation
        $few = $this->queries($url);
        foreach (range(1, 3) as $i) {
            $this->grow();
        }
        $this->queries($url); // the new branches and rates cleared the cache
        $many = $this->queries($url);

        $this->assertCount(count($few), $many, "{$url} runs more queries with more data:\n".implode("\n", $many));
        $this->assertLessThanOrEqual(20, count($many), "{$url} runs too many queries:\n".implode("\n", $many));
    }

    public function test_every_page_is_checked(): void
    {
        $pages = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $r) => in_array('GET', $r->methods()) && array_intersect(['admin', 'owner'], $r->gatherMiddleware()))
            ->map(fn (RoutingRoute $r) => $r->getName())->diff(self::SKIPPED);

        $this->assertEqualsCanonicalizing(array_keys(self::PAGES), $pages->values()->all(), 'Add new pages to QueryCountTest::PAGES.');
    }

    private function url(string $name): string
    {
        return route($name, match ($name) {
            'visits.show' => $this->visit,
            'branches.show', 'branches.edit' => $this->lot,
            'attendants.edit' => $this->attendant,
            default => [],
        }, false);
    }

    /** @return list<string> the SQL a page ran */
    private function queries(string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    /** One more branch, and at it and the first branch: a vehicle type, an attendant, a checked and an open shift, and visits of every kind. */
    private function grow(): void
    {
        $visits = app(VisitService::class);
        $shifts = app(ShiftService::class);
        foreach ([$this->lot, Lot::factory()->create(['organisation_id' => $this->admin->organisation_id])] as $lot) {
            $type = VehicleType::factory()->create(['lot_id' => $lot->id]);
            RateRule::factory()->create(['vehicle_type_id' => $type->id]);
            $attendant = User::factory()->attendant($lot)->create();
            $attendant->attendantSessions()->create(['lot_id' => $lot->id, 'login_at' => now()->subHours(8), 'device_id' => "phone-{$attendant->id}"]);
            $enter = fn (int $hoursAgo) => $visits->recordEntry($lot, $attendant, [
                'plate' => 'TN'.fake()->unique()->numerify('########'), 'vehicle_type_id' => $type->id, 'entry_at' => now()->subHours($hoursAgo),
            ]);

            $shift = $shifts->start($attendant);
            $visits->recordExit($enter(3), $attendant, PaymentMethod::Cash);
            $visits->recordExit($enter(14), $attendant, PaymentMethod::Upi);
            $shifts->check($shifts->endWithCash($shift, $attendant, 50), $this->admin, 50);
            $shifts->start($attendant);
            $visits->recordExit($enter(2), $attendant, PaymentMethod::Cash);
            $visits->cancel($enter(1), $this->admin, 'Typed twice');
            $enter(20); // past the branch's limit
            $visit = $enter(1);
            $visits->correctPlate($visit, $this->admin, 'KA'.fake()->unique()->numerify('########'), 'Misread');
            $this->visit ??= $visit;
            $this->attendant ??= $attendant;
        }
    }
}

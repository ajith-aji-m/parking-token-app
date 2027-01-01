<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\RateRule;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\OrganisationCache;
use App\Services\RateService;
use App\Services\VisitService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;

class OrganisationCacheTest extends AdminTestCase
{
    private function names(): array
    {
        return app(OrganisationCache::class)->branches($this->admin->organisation_id)->pluck('name')->all();
    }

    private function queries(callable $do): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $do();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_branches_are_read_once_and_again_after_a_change(): void
    {
        $this->assertSame(['Central Station Lot'], $this->names());
        $this->assertSame(0, $this->queries(fn () => $this->names()));

        $this->lot->update(['name' => 'Airport Lot']);
        $this->assertSame(['Airport Lot'], $this->names());

        $new = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'name' => 'Beach Lot']);
        $this->assertSame(['Airport Lot', 'Beach Lot'], $this->names());
        $new->delete();
        $this->assertSame(['Airport Lot'], $this->names());
    }

    public function test_each_organisation_has_its_own(): void
    {
        $this->names();
        $other = Lot::factory()->create(['name' => 'Not yours']);
        $this->assertSame(['Not yours'], app(OrganisationCache::class)->branches($other->organisation_id)->pluck('name')->all());
        $this->assertSame(['Central Station Lot'], $this->names());
        $this->actingAs($this->admin)->get("/shifts?branch={$other->id}")->assertNotFound();
    }

    public function test_a_new_rate_shows_at_once_on_vehicles_inside(): void
    {
        $car = VehicleType::factory()->create(['lot_id' => $this->lot->id]);
        RateRule::factory()->create(['vehicle_type_id' => $car->id]);
        $ravi = User::factory()->attendant($this->lot)->create();
        $fee = fn (string $plate, int $fee) => $this->actingAs($this->admin)->get('/visits/inside')
            ->assertInertia(fn (Assert $p) => $p->where('visits.data', fn ($rows) => (float) collect($rows)->firstWhere('plate', $plate)['fee'] === (float) $fee));

        app(VisitService::class)->recordEntry($this->lot, $ravi, ['plate' => 'TN01', 'vehicle_type_id' => $car->id]);
        $this->travel(1)->minutes();
        $fee('TN01', 30);

        app(RateService::class)->change($car, $this->admin, ['rule_type' => 'per_day', 'day_fee' => 99]);
        $this->travel(1)->minutes();
        app(VisitService::class)->recordEntry($this->lot, $ravi, ['plate' => 'TN02', 'vehicle_type_id' => $car->id]);
        $this->travel(1)->minutes();
        $fee('TN02', 99);
        $fee('TN01', 30); // keeps the rate from its time in
    }

    public function test_a_page_that_read_old_rows_during_a_change_does_not_keep_them(): void
    {
        $changed = false;
        DB::listen(function ($query) use (&$changed) {
            if (! $changed && str_starts_with($query->sql, 'select "id", "name", "timezone" from "lots"')) {
                $changed = true; // the page has its rows but hasn't cached them yet
                $this->lot->update(['name' => 'Renamed']);
            }
        });

        $this->assertSame(['Central Station Lot'], $this->names());
        $this->assertTrue($changed);
        $this->assertSame(['Renamed'], $this->names());
    }

    public function test_a_change_that_is_undone_clears_nothing(): void
    {
        $this->names();
        try {
            DB::transaction(function () {
                $this->lot->update(['name' => 'Never saved']);
                $this->assertSame(['Central Station Lot'], $this->names());
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $this->queries(fn () => $this->assertSame(['Central Station Lot'], $this->names())));
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\Lot;
use App\Models\User;
use App\Models\VehicleType;
use App\Services\AuditLogger;
use App\Services\AuditTrail;
use App\Services\VisitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class AuditLogTest extends AdminTestCase
{
    public function test_changes_are_shown_in_words(): void
    {
        $car = VehicleType::factory()->create(['lot_id' => $this->lot->id, 'name' => 'Car']);
        $second = Lot::factory()->create(['organisation_id' => $this->admin->organisation_id, 'name' => 'Airport Lot']);
        $ravi = User::factory()->attendant($this->lot)->create(['name' => 'Ravi']);
        $visit = app(VisitService::class)->recordEntry($this->lot, $ravi, ['plate' => 'TN01', 'vehicle_type_id' => $car->id]);
        app(VisitService::class)->correctPlate($visit, $this->admin, 'TN02', 'misread');
        $audit = app(AuditLogger::class);
        $audit->log($this->admin, 'rate_rule.changed', $car, 'rate_rule', null, ['rule_type' => 'hourly', 'first_minutes' => 120, 'first_fee' => '30.00', 'per_hour_fee' => '12.50', 'daily_cap' => '150.00', 'grace_minutes' => 10]);
        $audit->log($this->admin, 'attendant.moved', $ravi, 'lot_id', $this->lot->id, $second->id);
        $audit->log($this->admin, 'attendant.disabled', $ravi, 'active', true, false);
        $audit->log($this->admin, 'branch.updated', $second, 'open_ticket_hours', 12, 24);

        $this->actingAs($this->admin)->get('/audit')->assertOk()->assertInertia(fn ($page) => $page->component('audit/index')
            ->has('logs.data', 5)
            ->where('logs.data.0.subject', 'Airport Lot')->where('logs.data.0.change', ['field' => 'Long-stay limit (hours)', 'old' => '12', 'new' => '24'])
            ->where('logs.data.1.action', 'Attendant switched off')->where('logs.data.1.subject', 'Ravi')->where('logs.data.1.change', null)
            ->where('logs.data.2.change.old', 'Central Station Lot')->where('logs.data.2.change.new', 'Airport Lot')
            ->where('logs.data.3.subject', 'Car, Central Station Lot')->where('logs.data.3.change.new', '₹30 for 2 h, then ₹12.50 an hour, ₹150 a day at most, 10 min free')
            ->where('logs.data.4.subject', 'TN02')->where('logs.data.4.visit_id', $visit->id)->where('logs.data.4.reason', 'misread')->where('logs.data.4.user', $this->admin->name));
    }

    public function test_it_filters_by_user_action_and_day(): void
    {
        $audit = app(AuditLogger::class);
        $other = User::factory()->create(['organisation_id' => $this->admin->organisation_id]);
        $outsider = User::factory()->create();
        $at = function (string $time, User $user, string $action) use ($audit) {
            $this->travelTo(Carbon::parse($time, 'Asia/Kolkata'));
            $audit->log($user, $action, $user);
        };
        $at('2027-03-10 00:30', $this->admin, 'attendant.pin_reset'); // the 9th in UTC
        $at('2027-03-10 23:30', $other, 'attendant.pin_reset');
        $at('2027-03-11 00:30', $other, 'attendant.created');
        $at('2027-03-10 12:00', $outsider, 'attendant.created');

        $this->travelTo('2027-03-12 06:00:00');
        $this->actingAs($this->admin);
        $count = fn (string $query, int $n) => $this->get("/audit?{$query}")->assertOk()->assertInertia(fn ($page) => $page->has('logs.data', $n));
        $count('', 3);
        $count('from=2027-03-10&to=2027-03-10', 2);
        $count("user={$other->id}", 2);
        $count("user={$other->id}&action=attendant.created", 1);

        $this->get("/audit?user={$outsider->id}")->assertNotFound();
        $this->get('/audit?action=nope')->assertSessionHasErrors('action');
    }

    public function test_the_page_does_not_query_per_row(): void
    {
        $audit = app(AuditLogger::class);
        $add = fn () => $audit->log($this->admin, 'attendant.created', User::factory()->attendant($this->lot)->create(), 'lot_id', null, $this->lot->id);
        $add();
        $this->actingAs($this->admin)->get('/audit');

        $queries = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/audit')->assertOk();

            return count(DB::getQueryLog());
        };
        $one = $queries();
        foreach (range(1, 9) as $i) {
            $add();
        }
        $this->assertSame($one, $queries());
    }

    public function test_every_logged_action_has_a_name(): void
    {
        $code = collect(File::allFiles(app_path()))->reject(fn ($f) => $f->getFilename() === 'AuditTrail.php')->map->getContents()->implode("\n");
        preg_match_all("/'((?:attendant|branch|organisation|rate_rule|report|shift|vehicle_type|visit)\.[a-z_]+)'/", $code, $found);
        $this->assertGreaterThan(20, count(array_unique($found[1])));
        $this->assertSame([], array_values(array_diff(array_unique($found[1]), array_keys(AuditTrail::ACTIONS))));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RuleType;
use App\Models\Lot;
use App\Models\VehicleType;
use App\Services\FeeCalculator;
use App\Services\RateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RateController extends AdminController
{
    public function __construct(private RateService $rates, private FeeCalculator $fees) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $branches = $this->branchOptions($request);
        if (! $branches) {
            return to_route('branches.create')->with('success', 'Add a branch first, then set its rates.');
        }

        $lot = Lot::findOrFail($request->integer('branch') ?: $branches[0]['id']);
        $this->authorizeLot($request, $lot);

        $types = $lot->vehicleTypes()->with('currentRateRule')->get();
        $rows = $types->map(fn (VehicleType $t) => [
            ...$t->only(['id', 'name', 'sort_order', 'active']),
            'current_rate_rule' => $t->currentRateRule,
            'preview' => $t->currentRateRule ? $this->fees->preview($t->currentRateRule) : [],
        ]);

        return Inertia::render('rates/index', [
            'branches' => $branches,
            'branch' => $lot->only(['id', 'name']),
            'vehicleTypes' => $rows,
            'stay' => $this->stay($request, $types),
        ]);
    }

    /**
     * "Try a stay": what each switched-on type would pay now for ?hours=&minutes=.
     *
     * @param  Collection<int, VehicleType>  $types
     */
    private function stay(Request $request, Collection $types): ?array
    {
        $input = Validator::make($request->query(), [
            'hours' => ['required', 'integer', 'between:0,720'],
            'minutes' => ['required', 'integer', 'between:0,59'],
        ]);
        if ($input->fails()) {
            return null; // not asked for, or a hand-edited link
        }

        [$hours, $minutes] = [$request->integer('hours'), $request->integer('minutes')];
        $total = $hours * 60 + $minutes;

        return [
            'hours' => $hours,
            'minutes' => $minutes,
            'label' => $this->fees->label($total),
            'fees' => $types->where('active', true)->map(fn (VehicleType $t) => [
                ...$t->only(['id', 'name']),
                'fee' => $t->currentRateRule ? $this->fees->calculate($t->currentRateRule, $total) : null,
            ])->values(),
        ];
    }

    /** Save a type's rate from now on. The old rule is kept for past visits. */
    public function storeRule(Request $request, VehicleType $vehicleType): RedirectResponse
    {
        $this->authorizeLot($request, $vehicleType->lot);

        $data = $request->validate([
            'rule_type' => ['required', Rule::enum(RuleType::class)],
            'first_minutes' => ['required_if:rule_type,hourly', 'integer', 'min:15', 'max:1440'],
            'first_fee' => ['required_if:rule_type,hourly', 'numeric', 'min:0', 'max:100000'],
            'per_hour_fee' => ['required_if:rule_type,hourly', 'numeric', 'min:0', 'max:100000'],
            'daily_cap' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'day_fee' => ['required_if:rule_type,per_day', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        $this->rates->change($vehicleType, $request->user(), $data);

        return back()->with('success', "{$vehicleType->name} rate saved.");
    }

    /** Copy every rate from another of the admin's branches into this one. */
    public function copy(Request $request, Lot $branch): RedirectResponse
    {
        $this->authorizeLot($request, $branch);
        $data = $request->validate([
            'from' => ['required', 'integer', Rule::notIn([$branch->id]), Rule::exists('lots', 'id')->where('organisation_id', $branch->organisation_id)],
        ], ['from.*' => 'Pick another branch to copy from.']);

        $from = Lot::findOrFail($data['from']);
        $count = $this->rates->copy($from, $branch, $request->user());

        if (! array_sum($count)) {
            return back()->with('success', "{$branch->name} already has the same rates as {$from->name}.");
        }

        return back()->with('success', "Rates copied from {$from->name}: {$count['changed']} changed, {$count['added']} added.");
    }
}

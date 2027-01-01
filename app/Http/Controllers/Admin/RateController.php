<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RuleType;
use App\Models\Lot;
use App\Models\RateRule;
use App\Models\VehicleType;
use App\Services\AuditLogger;
use App\Services\FeeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RateController extends AdminController
{
    public function __construct(private AuditLogger $audit, private FeeCalculator $fees) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $branches = $this->branchOptions($request);
        if (! $branches) {
            return to_route('branches.create')->with('success', 'Add a branch first, then set its rates.');
        }

        $lot = Lot::findOrFail($request->integer('branch') ?: $branches[0]->id);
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

    /**
     * Saving a rate adds a new rule from now on and keeps the old one, so past
     * visits are still priced by the rule that was valid when they came in.
     */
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

        $old = $vehicleType->currentRateRule;
        $rule = RateRule::create([
            ...$data,
            'lot_id' => $vehicleType->lot_id,
            'vehicle_type_id' => $vehicleType->id,
            'valid_from' => now(),
            'created_by_user_id' => $request->user()->id,
        ]);
        $this->audit->log($request->user(), 'rate_rule.changed', $vehicleType, 'rate_rule', $old?->toArray(), $rule->toArray());

        return back()->with('success', "{$vehicleType->name} rate saved.");
    }
}

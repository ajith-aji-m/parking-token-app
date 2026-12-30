<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Enums\VisitStatus;
use App\Models\Lot;
use App\Models\VehicleType;
use App\Services\AuditLogger;
use App\Services\FeeCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends AdminController
{
    public function __construct(private AuditLogger $audit, private FeeCalculator $fees) {}

    public function index(Request $request): Response
    {
        $branches = $this->organisation($request)->lots()
            ->withCount([
                'attendants' => fn ($q) => $q->where('active', true),
                'visits as inside_count' => fn ($q) => $q->where('status', VisitStatus::Inside->value),
            ])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where('name', 'ilike', "%{$s}%"))
            ->orderBy('name')
            ->paginate(15)->withQueryString();

        return Inertia::render('branches/index', [
            'branches' => $branches,
            'filters' => ['search' => $request->string('search')->toString()],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('branches/form', ['branch' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $lot = $this->organisation($request)->lots()->create($this->validated($request));
        $this->audit->log($request->user(), 'branch.created', $lot, 'name', null, $lot->name);

        // Every new branch starts with the four common vehicle types.
        foreach (['Bike', 'Car', 'Auto', 'Heavy'] as $i => $name) {
            $lot->vehicleTypes()->create(['name' => $name, 'sort_order' => $i]);
        }

        return to_route('branches.index')->with('success', "Branch {$lot->name} added.");
    }

    /**
     * One branch in one place: today's numbers, its attendants and its rates.
     * Kept to a fixed number of queries however many attendants or vehicle types it has.
     */
    public function show(Request $request, Lot $branch): Response
    {
        $this->authorizeLot($request, $branch);

        // "Today" is the branch's own day, from midnight in its time zone.
        $dayStart = now($branch->timezone)->startOfDay()->utc();
        $longStayBefore = now()->subHours($branch->open_ticket_hours);

        // All of today's figures in one round trip, each subselect on an indexed column.
        $stats = DB::query()->selectRaw(
            '(select count(*) from visits where lot_id = ? and status = ?) as inside,
             (select count(*) from visits where lot_id = ? and status = ? and entry_at < ?) as long_stays,
             (select count(*) from visits where lot_id = ? and entry_at >= ?) as entries,
             (select count(*) from visits where lot_id = ? and status = ? and exit_at >= ?) as exits,
             (select coalesce(sum(amount), 0) from payments where lot_id = ? and paid_at >= ? and method = ?) as cash,
             (select coalesce(sum(amount), 0) from payments where lot_id = ? and paid_at >= ? and method <> ?) as upi',
            [
                $branch->id, VisitStatus::Inside->value,
                $branch->id, VisitStatus::Inside->value, $longStayBefore,
                $branch->id, $dayStart,
                $branch->id, VisitStatus::Exited->value, $dayStart,
                $branch->id, $dayStart, PaymentMethod::Cash->value,
                $branch->id, $dayStart, PaymentMethod::Cash->value,
            ],
        )->first();

        // Today's collection and "signed in now" come from subqueries in the same select.
        $attendants = $branch->attendants()
            ->select(['id', 'name', 'phone', 'active', 'lot_id'])
            ->withSum(['payments as collected_today' => fn ($q) => $q->where('lot_id', $branch->id)->where('paid_at', '>=', $dayStart)], 'amount')
            ->withExists(['attendantSessions as signed_in' => fn ($q) => $q->where('lot_id', $branch->id)->whereNull('logout_at')->where('login_at', '>=', now()->subDay())])
            ->orderByDesc('active')->orderBy('name')
            ->get();

        $vehicleTypes = $branch->vehicleTypes()->with('currentRateRule')->get()->map(fn (VehicleType $t) => [
            ...$t->only(['id', 'name', 'sort_order', 'active']),
            'current_rate_rule' => $t->currentRateRule,
            'preview' => $t->currentRateRule ? $this->fees->preview($t->currentRateRule) : [],
        ]);

        return Inertia::render('branches/show', [
            'branch' => $branch->only(['id', 'name', 'address', 'capacity', 'timezone', 'token_prefix', 'open_ticket_hours', 'auto_print', 'upi_id', 'active']),
            'stats' => [
                'inside' => (int) $stats->inside,
                'longStays' => (int) $stats->long_stays,
                'entries' => (int) $stats->entries,
                'exits' => (int) $stats->exits,
                'cash' => (float) $stats->cash,
                'upi' => (float) $stats->upi,
            ],
            'attendants' => $attendants->map(fn ($a) => [
                ...$a->only(['id', 'name', 'phone', 'active']),
                'collected_today' => (float) ($a->collected_today ?? 0),
                'signed_in' => (bool) $a->signed_in,
            ]),
            'vehicleTypes' => $vehicleTypes,
        ]);
    }

    public function edit(Request $request, Lot $branch): Response
    {
        $this->authorizeLot($request, $branch);

        return Inertia::render('branches/form', ['branch' => $branch]);
    }

    public function update(Request $request, Lot $branch): RedirectResponse
    {
        $this->authorizeLot($request, $branch);
        $data = $this->validated($request, $branch);

        foreach ($data as $field => $value) {
            if ($branch->{$field} != $value) {
                $this->audit->log($request->user(), 'branch.updated', $branch, $field, $branch->{$field}, $value);
            }
        }
        $branch->update($data);

        return to_route('branches.index')->with('success', "Branch {$branch->name} saved.");
    }

    private function validated(Request $request, ?Lot $lot = null): array
    {
        $orgId = $request->user()->organisation_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('lots')->where('organisation_id', $orgId)->ignore($lot?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'token_prefix' => ['required', 'string', 'max:4', 'regex:/^[A-Z0-9]+$/'],
            'open_ticket_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'auto_print' => ['boolean'],
            'upi_id' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]+@[\w]+$/'],
            'active' => ['boolean'],
        ], ['upi_id.regex' => 'Enter a UPI ID like name@okaxis.', 'token_prefix.regex' => 'Use capital letters or digits only.']);
    }
}

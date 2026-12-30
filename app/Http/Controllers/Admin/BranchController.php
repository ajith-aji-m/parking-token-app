<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VisitStatus;
use App\Models\Lot;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends AdminController
{
    public function __construct(private AuditLogger $audit) {}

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

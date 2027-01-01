<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\User;
use App\Services\AttendantAccess;
use App\Services\AttendantService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttendantController extends AdminController
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $branchId = $request->integer('branch') ?: null;

        $attendants = User::attendants()
            ->where('organisation_id', $request->user()->organisation_id)
            ->with([
                'lot:id,name',
                'openShift' => fn ($q) => $q->select('id', 'user_id', 'started_at')
                    ->withSum(['payments as cash_so_far' => fn ($p) => $p->where('method', PaymentMethod::Cash->value)], 'amount'),
            ])
            ->when($branchId, fn ($q) => $q->where('lot_id', $branchId))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->orderByDesc('active')->orderBy('name')
            ->paginate(20, ['id', 'name', 'phone', 'active', 'lot_id'])->withQueryString();

        return Inertia::render('attendants/index', [
            'attendants' => $attendants,
            'branches' => $this->branchOptions($request),
            'filters' => ['branch' => $branchId, 'search' => $request->string('search')->toString()],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('attendants/form', ['attendant' => null, 'branches' => $this->branchOptions($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null, pinRequired: true);

        $attendant = new User([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'role' => Role::Attendant,
            'active' => true,
            'lot_id' => $data['lot_id'],
            'pin_hash' => Hash::make($data['pin']),
        ]);
        $attendant->organisation_id = $request->user()->organisation_id;
        $attendant->save();

        $this->audit->log($request->user(), 'attendant.created', $attendant, 'lot_id', null, $attendant->lot_id);

        return to_route('attendants.index')->with('success', "{$attendant->name} added.");
    }

    public function edit(Request $request, User $attendant): Response
    {
        $this->authorizeAttendant($request, $attendant);

        return Inertia::render('attendants/form', [
            'attendant' => $attendant->only(['id', 'name', 'phone', 'active', 'lot_id']),
            'branches' => $this->branchOptions($request),
        ]);
    }

    public function update(Request $request, User $attendant, AttendantAccess $access): RedirectResponse
    {
        $this->authorizeAttendant($request, $attendant);
        $data = $this->validated($request, $attendant, pinRequired: false);

        if ($attendant->lot_id !== (int) $data['lot_id']) {
            $this->audit->log($request->user(), 'attendant.moved', $attendant, 'lot_id', $attendant->lot_id, $data['lot_id']);
        }

        $attendant->fill(['name' => $data['name'], 'phone' => $data['phone'], 'lot_id' => $data['lot_id']]);

        if (! empty($data['pin'])) {
            $attendant->pin_hash = Hash::make($data['pin']);
            $this->audit->log($request->user(), 'attendant.pin_reset', $attendant);
            $access->forgetTries($data['phone']);
        }
        $attendant->save();

        // A new PIN or branch means signing in again on the phone.
        if ($attendant->wasChanged(['pin_hash', 'lot_id'])) {
            $access->signOutEverywhere($attendant);
        }

        return to_route('attendants.index')->with('success', "{$attendant->name} saved.");
    }

    /** Switch an attendant on or off. An open shift must be ended too (`end_shift`) before switching off. */
    public function toggle(Request $request, User $attendant, AttendantService $attendants): RedirectResponse
    {
        $this->authorizeAttendant($request, $attendant);
        $endShift = $request->boolean('end_shift');

        // Ending a shift only goes with switching off, so a repeated click can't switch them back on.
        if (! $attendant->active && ! $endShift) {
            $attendants->switchOn($attendant, $request->user());

            return back()->with('success', "{$attendant->name} can sign in again.");
        }

        $ended = $attendants->switchOff($attendant, $request->user(), $endShift);
        $message = "{$attendant->name} is switched off and can't sign in.";
        if ($ended->isNotEmpty()) {
            $message .= ' Shift ended with ₹'.number_format((float) $ended->sum('cash_expected'), 2).' cash to hand over.';
        }

        return back()->with('success', $message);
    }

    private function authorizeAttendant(Request $request, User $attendant): void
    {
        abort_unless($attendant->role === Role::Attendant && $attendant->organisation_id === $request->user()->organisation_id, 404);
    }

    private function validated(Request $request, ?User $attendant, bool $pinRequired): array
    {
        $orgId = $request->user()->organisation_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^[6-9]\d{9}$/', Rule::unique('users', 'phone')->ignore($attendant?->id)],
            'lot_id' => ['required', 'integer', Rule::exists('lots', 'id')->where('organisation_id', $orgId)],
            'pin' => [$pinRequired ? 'required' : 'nullable', 'digits:4'],
        ], [
            'phone.regex' => 'Enter a 10-digit Indian mobile number.',
            'lot_id.required' => 'Pick the branch this attendant works at.',
            'pin.digits' => 'The PIN must be 4 digits.',
        ]);
    }
}

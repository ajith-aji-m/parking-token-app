<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\VisitStatus;
use App\Models\Payment;
use App\Models\User;
use App\Models\Visit;
use App\Services\BranchAlerts;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends AdminController
{
    public function __invoke(Request $request, BranchAlerts $alerts): Response
    {
        $org = $this->organisation($request);
        $lotIds = $org->lots()->pluck('id');
        $branchId = $request->integer('branch') ?: null;
        $scope = $branchId && $lotIds->contains($branchId) ? collect([$branchId]) : $lotIds;

        // Each figure is one aggregate query on indexed columns.
        $inside = Visit::whereIn('lot_id', $scope)->where('status', VisitStatus::Inside->value)->count();
        $todayEntries = Visit::whereIn('lot_id', $scope)->where('entry_at', '>=', today())->count();
        $collected = Payment::whereIn('lot_id', $scope)->where('paid_at', '>=', today())
            ->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method');

        $byAttendant = Payment::whereIn('payments.lot_id', $scope)->where('paid_at', '>=', today())
            ->join('users', 'users.id', '=', 'payments.user_id')
            ->selectRaw('users.name, SUM(payments.amount) as total, COUNT(*) as exits')
            ->groupBy('users.name')->orderByDesc('total')->limit(10)->get();

        $recent = Visit::whereIn('lot_id', $scope)
            ->with(['lot:id,name', 'vehicleType:id,name', 'entryUser:id,name'])
            ->latest('entry_at')->limit(8)
            ->get(['id', 'lot_id', 'plate', 'vehicle_type_id', 'token_no', 'entry_at', 'entry_user_id', 'status', 'fee']);

        return Inertia::render('dashboard', [
            'branches' => $this->branchOptions($request),
            'branchId' => $branchId,
            'stats' => [
                'branches' => $lotIds->count(),
                'attendants' => User::where('organisation_id', $org->id)->where('role', Role::Attendant->value)->where('active', true)->count(),
                'inside' => $inside,
                'todayEntries' => $todayEntries,
                'cash' => (float) ($collected[PaymentMethod::Cash->value] ?? 0),
                'upi' => (float) ($collected[PaymentMethod::Upi->value] ?? 0) + (float) ($collected[PaymentMethod::Online->value] ?? 0),
            ],
            'alerts' => $alerts->run($scope),
            'byAttendant' => $byAttendant,
            'recent' => $recent,
        ]);
    }
}

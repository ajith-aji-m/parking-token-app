<?php

namespace App\Http\Controllers\Admin;

use App\Services\VehiclesInside;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VisitController extends AdminController
{
    /** Vehicles inside now, at one branch or all of them. */
    public function inside(Request $request, VehiclesInside $vehicles): Response
    {
        $branches = $this->branchOptions($request);
        $lotIds = collect($branches)->pluck('id');
        $branchId = $request->integer('branch') ?: null;
        abort_if($branchId && ! $lotIds->contains($branchId), 404);

        $result = $vehicles->run($branchId ? collect([$branchId]) : $lotIds);

        return Inertia::render('visits/inside', [
            'branches' => $branches,
            'branchId' => $branchId,
            'visits' => $result['visits'],
            'stats' => ['inside' => $result['inside'], 'longStays' => $result['longStays']],
        ]);
    }
}

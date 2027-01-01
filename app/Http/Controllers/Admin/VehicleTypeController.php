<?php

namespace App\Http\Controllers\Admin;

use App\Models\Lot;
use App\Models\VehicleType;
use App\Services\VehicleTypeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleTypeController extends AdminController
{
    public function __construct(private VehicleTypeService $types) {}

    public function store(Request $request, Lot $branch): RedirectResponse
    {
        $this->authorizeLot($request, $branch);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('vehicle_types')->where('lot_id', $branch->id)],
        ]);

        $type = $this->types->create($branch, $request->user(), $data['name']);

        return back()->with('success', "{$type->name} added.");
    }

    public function rename(Request $request, VehicleType $vehicleType): RedirectResponse
    {
        $this->authorizeLot($request, $vehicleType->lot);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('vehicle_types')->where('lot_id', $vehicleType->lot_id)->ignore($vehicleType->id)],
        ], ['name.unique' => 'This branch already has a vehicle type with that name.']);

        $this->types->rename($vehicleType, $request->user(), $data['name']);

        return back()->with('success', "{$vehicleType->name} saved.");
    }

    /** Switch a type on or off. The UI asks to confirm before switching off. */
    public function active(Request $request, VehicleType $vehicleType): RedirectResponse
    {
        $this->authorizeLot($request, $vehicleType->lot);
        $request->validate(['active' => ['required', 'boolean']]);

        $this->types->setActive($vehicleType, $request->user(), $request->boolean('active'));

        return back()->with('success', $vehicleType->active ? "{$vehicleType->name} is switched on." : "{$vehicleType->name} is switched off.");
    }

    public function reorder(Request $request, Lot $branch): RedirectResponse
    {
        $this->authorizeLot($request, $branch);
        $data = $request->validate([
            'order' => ['required', 'array', 'max:200'],
            'order.*' => ['integer', 'distinct'],
        ]);

        $this->types->reorder($branch, $request->user(), array_map('intval', array_values($data['order'])));

        return back();
    }
}

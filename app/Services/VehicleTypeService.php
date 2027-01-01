<?php

namespace App\Services;

use App\Models\Lot;
use App\Models\User;
use App\Models\VehicleType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Types are switched off, never deleted, so past visits keep their type and rate. */
class VehicleTypeService
{
    public function __construct(private AuditLogger $audit) {}

    public function create(Lot $lot, User $by, string $name): VehicleType
    {
        return DB::transaction(function () use ($lot, $by, $name) {
            $type = $lot->vehicleTypes()->create(['name' => $name, 'sort_order' => $lot->vehicleTypes()->max('sort_order') + 1]);
            $this->audit->log($by, 'vehicle_type.created', $type, 'name', null, $type->name);

            return $type;
        });
    }

    public function rename(VehicleType $type, User $by, string $name): void
    {
        if ($type->name === $name) {
            return;
        }

        DB::transaction(function () use ($type, $by, $name) {
            $old = $type->name;
            $type->update(['name' => $name]);
            $this->audit->log($by, 'vehicle_type.renamed', $type, 'name', $old, $name);
        });
    }

    public function setActive(VehicleType $type, User $by, bool $active): void
    {
        if ($type->active === $active) {
            return;
        }

        DB::transaction(function () use ($type, $by, $active) {
            $type->update(['active' => $active]);
            $this->audit->log($by, $active ? 'vehicle_type.enabled' : 'vehicle_type.disabled', $type, 'active', ! $active, $active);
        });
    }

    /**
     * Put a branch's types in the given order. The list must name every type once.
     *
     * @param  list<int>  $ids
     */
    public function reorder(Lot $lot, User $by, array $ids): void
    {
        DB::transaction(function () use ($lot, $by, $ids) {
            $types = $lot->vehicleTypes()->lockForUpdate()->get()->keyBy('id');
            $old = $types->keys()->all();

            if (collect($ids)->sort()->values()->all() !== collect($old)->sort()->values()->all()) {
                throw ValidationException::withMessages(['order' => 'The vehicle types have changed. Check the list and try again.']);
            }
            if ($ids === $old) {
                return;
            }

            foreach ($ids as $position => $id) {
                $types[$id]->update(['sort_order' => $position]); // only changed rows are written
            }
            $this->audit->log($by, 'vehicle_type.reordered', $lot, 'sort_order', $old, $ids);
        });
    }
}

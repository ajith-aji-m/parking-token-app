<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lot;
use App\Models\Organisation;
use App\Services\OrganisationCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

abstract class AdminController extends Controller
{
    /** Used when a page covers branches in general, not one branch. */
    protected const DEFAULT_TIMEZONE = 'Asia/Kolkata';

    protected function organisation(Request $request): Organisation
    {
        return $request->user()->organisation;
    }

    /** Every branch an admin touches must belong to their organisation. */
    protected function authorizeLot(Request $request, Lot $lot): void
    {
        abort_unless($lot->organisation_id === $request->user()->organisation_id, 404);
    }

    protected function branchOptions(Request $request): array
    {
        return $this->branches($request)->map->only(['id', 'name'])->all();
    }

    /** @return Collection<int, Lot> the organisation's branches with id, name and timezone, by name */
    protected function branches(Request $request): Collection
    {
        return app(OrganisationCache::class)->branches($request->user()->organisation_id);
    }
}

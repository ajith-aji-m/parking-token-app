<?php

namespace App\Services;

use App\Models\Lot;
use App\Models\RateRule;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An organisation's branches and rate rules, which nearly every page reads and which
 * rarely change. For showing things only: an exit is always priced from the database.
 *
 * Keys hold a version that changes after each write, so a page that read the old rows
 * just before a change can't put them back in the cache after it.
 */
class OrganisationCache
{
    private const SECONDS = 86400;

    /** @return Collection<int, Lot> id, name and timezone, by name */
    public function branches(int $organisationId): Collection
    {
        return Lot::hydrate($this->remember($organisationId, 'branches', fn () => Lot::where('organisation_id', $organisationId)
            ->orderBy('name')->toBase()->get(['id', 'name', 'timezone'])));
    }

    /** @return \Illuminate\Support\Collection<int, Collection<int, RateRule>> by vehicle type, newest first */
    public function rateRules(int $organisationId): \Illuminate\Support\Collection
    {
        return RateRule::hydrate($this->remember($organisationId, 'rate-rules', fn () => RateRule::query()
            ->whereIn('lot_id', Lot::where('organisation_id', $organisationId)->select('id'))
            ->orderByDesc('valid_from')->orderByDesc('id')->toBase()
            ->get(['id', 'lot_id', 'vehicle_type_id', 'rule_type', 'first_minutes', 'first_fee', 'per_hour_fee', 'daily_cap', 'day_fee', 'grace_minutes', 'valid_from'])))
            ->groupBy('vehicle_type_id');
    }

    /** Called when a branch or rate rule is saved; takes effect once the change is committed. */
    public static function forget(int $organisationId): void
    {
        DB::afterCommit(fn () => Cache::forever(self::versionKey($organisationId), Str::random(12)));
    }

    /** @return list<array<string, mixed>> plain rows, which are small and safe to cache */
    private function remember(int $organisationId, string $what, Closure $rows): array
    {
        $version = Cache::rememberForever(self::versionKey($organisationId), fn () => Str::random(12));

        return Cache::remember("org:{$organisationId}:{$version}:{$what}", self::SECONDS, fn () => $rows()->map(fn ($row) => (array) $row)->all());
    }

    private static function versionKey(int $organisationId): string
    {
        return "org:{$organisationId}:version";
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/** The time a report covers: whole days or whole months in one time zone. The end is not included. */
final readonly class ReportRange
{
    /** The longest range for each grouping, in that unit. */
    public const LIMITS = ['day' => 92, 'month' => 24];

    private function __construct(public Carbon $first, public Carbon $end, public string $by) {}

    /**
     * The last 30 days, or 12 months, unless dates (YYYY-MM-DD, both included) are given.
     *
     * @param  'day'|'month'  $by
     */
    public static function make(string $by, string $timezone, ?string $from = null, ?string $to = null): self
    {
        $start = fn (Carbon $date) => $by === 'month' ? $date->startOfMonth() : $date->startOfDay();
        $day = fn (string $date) => $start(Carbon::createFromFormat('Y-m-d', $date, $timezone));

        $last = $to ? $day($to) : $start(now($timezone));
        $first = $from ? $day($from) : $last->copy()->sub($by, $by === 'month' ? 11 : 29);
        // A start without an end can lie in the future.
        $first = $first->min($last)->max($last->copy()->sub($by, self::LIMITS[$by] - 1));

        return new self($first, $last->copy()->add($by, 1), $by);
    }

    /** The first day, as YYYY-MM-DD. */
    public function from(): string
    {
        return $this->first->format('Y-m-d');
    }

    /** The last day, included, as YYYY-MM-DD. */
    public function to(): string
    {
        return $this->end->copy()->subDay()->format('Y-m-d');
    }

    /** Every day or month in the range, so a chart also shows the empty ones. @return list<string> */
    public function periods(): array
    {
        $periods = [];
        for ($at = $this->first->copy(); $at->lt($this->end); $at->add($this->by, 1)) {
            $periods[] = $at->format($this->by === 'month' ? 'Y-m' : 'Y-m-d');
        }

        return $periods;
    }
}

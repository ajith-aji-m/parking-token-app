<?php

namespace App\Services;

use App\Enums\RuleType;
use App\Models\RateRule;

/**
 * Works out the parking fee for a stay. Pure maths, no database calls,
 * so the mobile app can mirror it and the server can re-check on sync.
 */
class FeeCalculator
{
    private const DAY = 1440;

    public function calculate(RateRule $rule, int $minutes): float
    {
        $minutes = max(0, $minutes);

        if ($minutes <= $rule->grace_minutes) {
            return 0.0;
        }

        if ($rule->rule_type === RuleType::PerDay) {
            return round(max(1, (int) ceil($minutes / self::DAY)) * (float) $rule->day_fee, 2);
        }

        // Hourly with an optional daily cap: each full 24h block costs at most the cap.
        $cap = $rule->daily_cap !== null ? (float) $rule->daily_cap : null;

        if ($cap === null) {
            return round($this->hourly($rule, $minutes), 2);
        }

        $fullDays = intdiv($minutes, self::DAY);
        $rest = $minutes % self::DAY;
        $fee = $fullDays * $cap;

        if ($rest > 0) {
            // A later day starts a fresh charge (first period again), capped.
            $fee += min($cap, $this->hourly($rule, $rest));
        }

        return round($fee, 2);
    }

    private function hourly(RateRule $rule, int $minutes): float
    {
        $fee = (float) $rule->first_fee;

        if ($minutes > $rule->first_minutes) {
            $extraHours = (int) ceil(($minutes - $rule->first_minutes) / 60);
            $fee += $extraHours * (float) $rule->per_hour_fee;
        }

        return $fee;
    }

    /**
     * How calculate() gets to its fee, as lines that add up to it.
     *
     * @return list<array{label: string, amount: float}>
     */
    public function breakdown(RateRule $rule, int $minutes): array
    {
        $minutes = max(0, $minutes);

        if ($minutes <= $rule->grace_minutes) {
            return [['label' => "Within the {$rule->grace_minutes} free minutes", 'amount' => 0.0]];
        }

        if ($rule->rule_type === RuleType::PerDay) {
            $days = max(1, (int) ceil($minutes / self::DAY));

            return [['label' => $this->count($days, 'day').' at '.$this->rupees($rule->day_fee), 'amount' => round($days * (float) $rule->day_fee, 2)]];
        }

        $lines = [];
        $cap = $rule->daily_cap !== null ? (float) $rule->daily_cap : null;
        $rest = $minutes;

        if ($cap !== null && $fullDays = intdiv($minutes, self::DAY)) {
            $lines[] = ['label' => $this->count($fullDays, 'full day').' at the '.$this->rupees($cap).' daily cap', 'amount' => round($fullDays * $cap, 2)];
            $rest = $minutes % self::DAY;
        }

        if ($rest > 0) {
            $lines[] = ['label' => 'First '.$this->label($rule->first_minutes), 'amount' => (float) $rule->first_fee];

            if ($rest > $rule->first_minutes) {
                $hours = (int) ceil(($rest - $rule->first_minutes) / 60);
                $lines[] = ['label' => $this->count($hours, 'extra hour').' at '.$this->rupees($rule->per_hour_fee), 'amount' => round($hours * (float) $rule->per_hour_fee, 2)];
            }

            $over = $cap === null ? 0 : $this->hourly($rule, $rest) - $cap;
            if ($over > 0) {
                $lines[] = ['label' => 'Over the '.$this->rupees($cap).' daily cap', 'amount' => -round($over, 2)];
            }
        }

        return $lines;
    }

    private function count(int $n, string $unit): string
    {
        return $n.' '.$unit.($n === 1 ? '' : 's');
    }

    private function rupees(string|float $amount): string
    {
        $amount = (float) $amount;

        return '₹'.number_format($amount, floor($amount) === $amount ? 0 : 2);
    }

    /** Sample stays shown as a preview on the Rates page. */
    public function preview(RateRule $rule): array
    {
        return collect([30, 120, 200, 480, 1560])
            ->map(fn (int $m) => ['minutes' => $m, 'label' => $this->label($m), 'fee' => $this->calculate($rule, $m)])
            ->all();
    }

    public function label(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? "{$h} h " : '').($m || ! $h ? "{$m} min" : ''));
    }
}

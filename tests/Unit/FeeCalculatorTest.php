<?php

namespace Tests\Unit;

use App\Models\RateRule;
use App\Services\FeeCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeeCalculatorTest extends TestCase
{
    private function car(): RateRule
    {
        // Car: Rs 30 for the first 2 hours, Rs 10 per hour after, Rs 150 cap per day, 10 min free.
        return new RateRule(['rule_type' => 'hourly', 'first_minutes' => 120, 'first_fee' => 30, 'per_hour_fee' => 10, 'daily_cap' => 150, 'grace_minutes' => 10]);
    }

    public static function carStays(): array
    {
        return [
            'inside grace' => [10, 0],
            'just after grace' => [11, 30],
            'first period' => [120, 30],
            'one extra hour started' => [121, 40],
            '3 h 20 min' => [200, 50],
            'capped day' => [1439, 150],
            'exactly one day' => [1440, 150],
            'one day and 2 h' => [1560, 180],
        ];
    }

    #[DataProvider('carStays')]
    public function test_hourly_rule_with_daily_cap(int $minutes, float $expected): void
    {
        $this->assertSame((float) $expected, (new FeeCalculator)->calculate($this->car(), $minutes));
    }

    public function test_per_day_rule_charges_each_started_day(): void
    {
        $rule = new RateRule(['rule_type' => 'per_day', 'day_fee' => 100, 'grace_minutes' => 0]);
        $calc = new FeeCalculator;

        $this->assertSame(100.0, $calc->calculate($rule, 30));
        $this->assertSame(100.0, $calc->calculate($rule, 1440));
        $this->assertSame(200.0, $calc->calculate($rule, 1441));
    }

    public function test_hourly_rule_without_cap(): void
    {
        $rule = new RateRule(['rule_type' => 'hourly', 'first_minutes' => 60, 'first_fee' => 20, 'per_hour_fee' => 10, 'daily_cap' => null, 'grace_minutes' => 0]);

        $this->assertSame(20.0 + 23 * 10 + 10, (new FeeCalculator)->calculate($rule, 1500));
    }
}

<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\VisitStatus;
use App\Models\Lot;
use App\Models\Organisation;
use App\Models\Payment;
use App\Models\RateRule;
use App\Models\Shift;
use App\Models\User;
use App\Models\Visit;
use App\Services\FeeCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Demo data: one organisation, two branches, three attendants, rates for every
 * vehicle type, and a day of entries, exits and payments.
 *
 * Admin login: admin@example.com / password. Attendant PIN: 1234.
 */
class DatabaseSeeder extends Seeder
{
    public function run(FeeCalculator $fees): void
    {
        $org = Organisation::create(['name' => 'Demo Parking Services', 'phone' => '9876500000']);

        $admin = new User(['name' => 'Demo Admin', 'email' => 'admin@example.com', 'password' => Hash::make('password'), 'role' => Role::Admin, 'active' => true]);
        $admin->organisation_id = $org->id;
        $admin->email_verified_at = now();
        $admin->save();

        $rates = [
            'Bike' => ['first_minutes' => 120, 'first_fee' => 10, 'per_hour_fee' => 5, 'daily_cap' => 50],
            'Car' => ['first_minutes' => 120, 'first_fee' => 30, 'per_hour_fee' => 10, 'daily_cap' => 150],
            'Auto' => ['first_minutes' => 120, 'first_fee' => 20, 'per_hour_fee' => 10, 'daily_cap' => 100],
            'Heavy' => ['first_minutes' => 60, 'first_fee' => 50, 'per_hour_fee' => 25, 'daily_cap' => 300],
        ];

        $branches = [
            ['name' => 'Central Station Lot', 'address' => 'Platform 1 side, Central Railway Station', 'capacity' => 200, 'token_prefix' => 'A', 'upi_id' => 'demoparking@okaxis', 'staff' => ['Ravi Kumar', 'Selvi M']],
            ['name' => 'City Mall Parking', 'address' => 'Basement 1, City Mall', 'capacity' => 120, 'token_prefix' => 'B', 'upi_id' => null, 'staff' => ['Arun S']],
        ];

        $phone = 9000000001;
        foreach ($branches as $b) {
            $lot = $org->lots()->create(collect($b)->except('staff')->all());

            foreach (array_keys($rates) as $i => $name) {
                $type = $lot->vehicleTypes()->create(['name' => $name, 'sort_order' => $i]);
                RateRule::create([...$rates[$name], 'lot_id' => $lot->id, 'vehicle_type_id' => $type->id, 'rule_type' => 'hourly', 'grace_minutes' => 10, 'valid_from' => now()->subMonth(), 'created_by_user_id' => $admin->id]);
            }

            $staff = collect($b['staff'])->map(function ($name) use ($org, $lot, &$phone) {
                $u = new User(['name' => $name, 'phone' => (string) $phone++, 'role' => Role::Attendant, 'active' => true, 'lot_id' => $lot->id, 'pin_hash' => Hash::make('1234')]);
                $u->organisation_id = $org->id;
                $u->save();

                return $u;
            });

            $this->seedDay($lot, $staff->all(), $fees);
        }

        $this->command?->info('Admin login: admin@example.com / password · attendant PIN 1234');
    }

    private function seedDay(Lot $lot, array $staff, FeeCalculator $fees): void
    {
        $types = $lot->vehicleTypes()->with('currentRateRule')->get();
        $start = now()->subHours(10);
        $shifts = collect($staff)->mapWithKeys(fn ($u) => [$u->id => Shift::create(['user_id' => $u->id, 'lot_id' => $lot->id, 'started_at' => $start])]);
        $states = ['TN', 'KA', 'KL', 'AP'];

        for ($i = 1; $i <= 30; $i++) {
            $type = $types[$i % 3 === 0 ? 0 : 1]; // mostly cars, some bikes
            $entryAt = $start->copy()->addMinutes($i * 17);
            if ($entryAt->isFuture()) {
                $entryAt = now()->subMinutes(30 - $i + 5);
            }
            $attendant = $staff[$i % count($staff)];
            $exited = $i % 4 !== 0;

            $visit = Visit::create([
                'id' => (string) Str::uuid(),
                'lot_id' => $lot->id,
                'plate' => $states[$i % 4].sprintf('%02d', 1 + $i % 60).chr(65 + $i % 26).chr(66 + $i % 24).sprintf('%04d', 1000 + $i * 37),
                'vehicle_type_id' => $type->id,
                'token_no' => sprintf('%s-%04d', $lot->token_prefix, $i),
                'entry_at' => $entryAt,
                'entry_user_id' => $attendant->id,
                'status' => VisitStatus::Inside,
                'synced_at' => $entryAt,
            ]);

            if (! $exited) {
                continue;
            }

            $exitAt = $entryAt->copy()->addMinutes(40 + ($i * 23) % 300);
            if ($exitAt->isFuture()) {
                continue;
            }
            $minutes = (int) $entryAt->diffInMinutes($exitAt);
            $fee = $fees->calculate($type->currentRateRule, $minutes);
            $visit->update(['exit_at' => $exitAt, 'exit_user_id' => $attendant->id, 'minutes' => $minutes, 'fee' => $fee, 'status' => VisitStatus::Exited]);

            if ($fee > 0) {
                Payment::create([
                    'id' => (string) Str::uuid(), 'visit_id' => $visit->id, 'lot_id' => $lot->id, 'shift_id' => $shifts[$attendant->id]->id,
                    'amount' => $fee, 'method' => $i % 3 === 0 ? PaymentMethod::Upi : PaymentMethod::Cash, 'user_id' => $attendant->id, 'paid_at' => $exitAt,
                ]);
            }
        }

        foreach ($shifts as $shift) {
            $shift->update([
                'cash_expected' => $shift->payments()->where('method', 'cash')->sum('amount'),
                'upi_total' => $shift->payments()->where('method', 'upi')->sum('amount'),
            ]);
        }
    }
}

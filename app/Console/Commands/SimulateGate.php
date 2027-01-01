<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Models\Lot;
use App\Models\User;
use App\Services\VisitService;
use Illuminate\Console\Command;

/**
 * Plays a few gate events (entries and exits) through the real VisitService so
 * you can watch the admin dashboard update live over Reverb before the mobile
 * app exists. Needs `php artisan reverb:start` and `php artisan queue:work`.
 */
class SimulateGate extends Command
{
    protected $signature = 'parking:simulate {--lot= : Branch id (default: first branch)} {--count=5 : Number of events} {--delay=2 : Seconds between events}';

    protected $description = 'Simulate gate entries and exits to test the live dashboard';

    public function handle(VisitService $visits): int
    {
        $lot = $this->option('lot') ? Lot::findOrFail($this->option('lot')) : Lot::firstOrFail();
        $attendant = User::attendants()->where('lot_id', $lot->id)->where('active', true)->first();
        if (! $attendant) {
            $this->error("No active attendant at {$lot->name}.");

            return self::FAILURE;
        }
        $types = $lot->vehicleTypes()->active()->pluck('id');
        if ($types->isEmpty()) {
            $this->error("No vehicle types are switched on at {$lot->name}.");

            return self::FAILURE;
        }

        for ($i = 0; $i < (int) $this->option('count'); $i++) {
            $inside = $lot->visits()->inside()->inRandomOrder()->first();

            if ($inside && random_int(0, 1)) {
                $v = $visits->recordExit($inside, $attendant, random_int(0, 2) ? PaymentMethod::Cash : PaymentMethod::Upi);
                $this->line("Exit  {$v->plate}  ₹{$v->fee}");
            } else {
                $v = $visits->recordEntry($lot, $attendant, [
                    'plate' => 'TN'.random_int(10, 99).chr(random_int(65, 90)).chr(random_int(65, 90)).random_int(1000, 9999),
                    'vehicle_type_id' => $types->random(),
                ]);
                $this->line("Entry {$v->plate}  {$v->token_no}");
            }

            sleep((int) $this->option('delay'));
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Events;

use App\Models\Visit;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired on every entry, exit, close or correction. Broadcast through Reverb (queued, after
 * the DB commit) so the admin dashboard updates live without polling.
 */
class LotActivity implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $organisationId,
        public int $lotId,
        public string $type,     // entry | exit | closed | cancelled | corrected
        public string $visitId,
        public string $plate,
        public ?float $amount = null,
        public ?string $method = null,
    ) {}

    public static function fromVisit(Visit $visit, string $type, ?float $amount = null, ?string $method = null): self
    {
        return new self($visit->lot->organisation_id, $visit->lot_id, $type, $visit->id, $visit->plate, $amount, $method);
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("organisation.{$this->organisationId}")];
    }

    public function broadcastAs(): string
    {
        return 'lot.activity';
    }
}

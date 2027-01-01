<?php

namespace App\Services;

use App\Models\Visit;

/**
 * The link in a ticket's QR code: /t/{visit id}?s={signature}. It is signed with the
 * branch's own key, which phones get in their config, so they can print it offline.
 */
class TicketLink
{
    private const LENGTH = 16;

    public function for(Visit $visit): string
    {
        return route('ticket', ['visit' => $visit->id, 's' => $this->signature($visit->lot->ticket_key, $visit->id)]);
    }

    public function valid(Visit $visit, string $signature): bool
    {
        return hash_equals($this->signature($visit->lot->ticket_key, $visit->id), $signature);
    }

    /** The start of an HMAC-SHA256 of the lower-case visit id, in hex. */
    public function signature(string $key, string $visitId): string
    {
        return substr(hash_hmac('sha256', strtolower($visitId), $key), 0, self::LENGTH);
    }
}

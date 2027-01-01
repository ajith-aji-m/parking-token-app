<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use App\Services\OnlinePayments;
use App\Services\TicketLink;
use App\Services\VisitService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What a driver sees after scanning the QR on their slip. No sign-in. */
class TicketController extends Controller
{
    public function __invoke(Request $request, string $visit, TicketLink $links, VisitService $visits, OnlinePayments $payments): Response
    {
        $ticket = Visit::with(['lot:id,name,address,timezone,ticket_key,organisation_id', 'lot.organisation:id,name', 'vehicleType:id,name'])->find($visit);

        // A wrong signature and a ticket that hasn't synced yet look the same.
        $found = $ticket && $links->valid($ticket, $request->string('s')->toString());

        return response()
            ->view('ticket', [
                'visit' => $found ? $ticket : null,
                'cost' => $found ? $visits->costSoFar($ticket) : null,
                'canPay' => $found && $payments->canPay($ticket),
                'query' => ['visit' => $visit, 's' => $request->string('s')->toString()],
            ], $found ? 200 : 404)
            ->withHeaders(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'strict-origin']);
    }
}

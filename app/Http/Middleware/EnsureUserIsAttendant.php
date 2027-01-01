<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Gate endpoints are for active attendants who have a branch. */
class EnsureUserIsAttendant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && ! $user->isAdmin() && $user->active && $user->lot_id && $user->tokenCan('gate'), 403, 'Your sign-in is switched off. Ask your admin.');

        return $next($request);
    }
}

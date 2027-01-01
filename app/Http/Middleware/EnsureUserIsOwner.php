<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The app's owner screens are for active admins. */
class EnsureUserIsOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && $user->isAdmin() && $user->active && $user->organisation_id && $user->tokenCan('owner'), 403, 'Only an active admin can open this.');

        return $next($request);
    }
}

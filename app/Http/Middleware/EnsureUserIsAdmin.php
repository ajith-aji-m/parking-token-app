<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Only active admins may use the admin web app. */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin() || ! $user->active || ! $user->organisation_id) {
            Auth::guard('web')->logout();

            return redirect()->route('login')->withErrors(['email' => 'Only an active admin can open the admin dashboard.']);
        }

        return $next($request);
    }
}

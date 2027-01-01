<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Many drivers can share one mobile network address, so the tight limit is per ticket.
        RateLimiter::for('ticket', fn (Request $request) => [
            Limit::perMinute(600)->by($request->ip()),
            Limit::perMinute(30)->by($request->ip().'|'.$request->route('visit')),
        ]);
    }
}

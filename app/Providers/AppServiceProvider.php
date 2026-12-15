<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\User;
use App\Observers\OrderObserver;
use App\Observers\UserObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Http\Request;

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
        Order::observe(OrderObserver::class);
        User::observe(UserObserver::class);

        // OI-10 — rate limiting (throttle) across the v1 API group.
        //
        // A generous per-user baseline backstop on the whole authenticated
        // group (DDoS / runaway-client protection), layered with tight limits
        // on the sensitive, balance-moving / reward-triggering operations.
        //
        // Every limiter is keyed by authenticated user id, with the IP only as
        // a pre-auth fallback — so limits are per-user, not per-IP.
        $key = fn (Request $request): string =>
            (string) ($request->user()?->id ?: $request->ip() ?: 'anonymous');

        // Baseline backstop for the authenticated group.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(1000)->by($key($request)));

        // Sensitive operations (tight per-user ceilings).
        RateLimiter::for('transfer', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
        RateLimiter::for('rewards', fn (Request $request) => Limit::perMinute(30)->by($key($request)));
    }
}

<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public const HOME = '/home';

    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            // Versioned API (preferred for new clients)
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('v1.')
                ->group(base_path('routes/api.php'));

            // Legacy un-versioned API (kept so existing frontends keep working)
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(300)->by($request->user()?->id ?: $request->ip());
        });

        // Brute-force protection for admin + guest login.
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('email'));
            return [
                Limit::perMinute(5)->by('login:' . $email . '|' . $request->ip()),
                Limit::perMinute(20)->by('login-ip:' . $request->ip()),
            ];
        });

        // Account creation (admin register + guest sign up).
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by('register:' . $request->ip());
        });

        // Bakong QR generation / verification (client polls verify every 5s).
        RateLimiter::for('payment', function (Request $request) {
            return Limit::perMinute(60)->by('payment:' . $request->ip());
        });

        // Public in-room concierge requests, feedback, chat, and room-service orders.
        RateLimiter::for('concierge', function (Request $request) {
            return Limit::perMinute(60)->by('concierge:' . $request->ip());
        });
    }
}

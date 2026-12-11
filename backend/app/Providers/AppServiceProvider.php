<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\ServeCommand;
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
        // artisan serve geeft op windows TEMP nie door aan php. Zonder temp-map kan php geen upload
        // en geen POST groter dan 16 kB aannemen (de profielfoto), nog voor laravel begint.
        ServeCommand::$passthroughVariables[] = 'TEMP';
        ServeCommand::$passthroughVariables[] = 'TMP';

        // per mail + ip, iedereen op dezelfde wifi heeft hetzelfde ip.
        // met naam, want throttle:5,1 deelt zijn teller met de throttle van alle api routes
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('email').'|'.$request->ip());
        });
    }
}

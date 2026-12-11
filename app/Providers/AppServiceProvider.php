<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Build the FPM Connect gateway by hand: its optional HTTP client would otherwise be filled in by Laravel with a
        // plain Guzzle client that THROWS on 401/403, which hid "no access" and broke the one retry on an expired pass
        // (the screens then said "FPM Connect is not reachable"). 2026-12-11.
        $this->app->bind(\App\Support\FpmConnectGateway::class, function () {
            return new \App\Support\FpmConnectGateway();
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);

        if( !$this->app->environment('local') ) {
            \URL::forceScheme('https');
        }
    }
}

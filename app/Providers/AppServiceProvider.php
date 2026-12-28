<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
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
        $this->app->singleton(\App\Services\ActivityRecorder::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::defaultView('pagination::bootstrap-5');
        Paginator::defaultSimpleView('pagination::simple-bootstrap-4');
        $this->app->make(\App\Services\ActivityRecorder::class)->listen();

        // signed out on purpose: this phone / browser stops getting that person's chat notifications
        // (the logout form carries the device's push address, see layouts/navbar_scripts)
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function () {
            $endpoint = request()->input('push_endpoint');
            if (is_string($endpoint)) {
                \App\Services\WebPush::forget($endpoint);
            }
        });
    }
}

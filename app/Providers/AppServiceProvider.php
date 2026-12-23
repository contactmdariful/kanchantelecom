<?php

namespace App\Providers;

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
        \App\Services\DataVersion::watch();

        \Illuminate\Support\Facades\Event::listen('eloquent.saving: *', function (string $event, array $data) {
            \App\Services\Db\ColumnDefaults::apply($data[0]);
            \App\Services\Db\UniqueRules::check($data[0]);
        });
        \Illuminate\Support\Facades\Event::listen('eloquent.creating: *', function (string $event, array $data) {
            \App\Services\Shop\ShopWritableGuard::check($data[0]);
        });
        \Illuminate\Support\Facades\Event::listen('eloquent.updating: *', function (string $event, array $data) {
            \App\Services\Shop\ShopWritableGuard::check($data[0]);
        });
    }
}

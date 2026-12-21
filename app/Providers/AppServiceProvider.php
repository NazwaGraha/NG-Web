<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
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
        Paginator::useBootstrapThree();

        // Pastikan canonical, sitemap, dan asset URL di produksi selalu konsisten HTTPS & non-www
        if ($this->app->environment('production')) {
            $appUrl = rtrim((string) config('app.url', ''), '/');
            if ($appUrl !== '' && str_starts_with($appUrl, 'https://')) {
                URL::forceRootUrl($appUrl);
                URL::forceScheme('https');
            }
        }
    }
}

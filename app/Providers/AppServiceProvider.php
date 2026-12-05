<?php

namespace App\Providers;

use App\Services\SiteSettingsService;
use Illuminate\Support\Facades\View;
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
        SiteSettingsService::syncRuntimeRazorpayConfig();

        View::composer(['welcome', 'pages.*', 'layouts.public'], function ($view): void {
            $view->with('site', SiteSettingsService::getFrontendSettings());
        });

        View::composer('*', function ($view): void {
            $view->with('brandName', SiteSettingsService::brandName());
            $view->with('brandLogoUrl', SiteSettingsService::brandLogoUrl());
            $view->with('brandFaviconUrl', SiteSettingsService::brandFaviconUrl());
        });
    }
}

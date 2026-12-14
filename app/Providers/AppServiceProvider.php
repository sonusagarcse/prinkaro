<?php

namespace App\Providers;

use App\Services\SiteSettingsService;
use Illuminate\Pagination\Paginator;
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
        Paginator::useBootstrapFive();
        SiteSettingsService::syncRuntimeRazorpayConfig();
        SiteSettingsService::syncRuntimeMailConfig();

        View::composer(['welcome', 'pages.*', 'layouts.public', 'layouts.app'], function ($view): void {
            $view->with('site', SiteSettingsService::getFrontendSettings());
        });

        View::composer('*', function ($view): void {
            $view->with('brandName', SiteSettingsService::brandName());
            $view->with('brandLogoUrl', SiteSettingsService::brandLogoUrl());
            $view->with('dashboardBrandLogoUrl', SiteSettingsService::dashboardBrandLogoUrl());
            $view->with('brandFaviconUrl', SiteSettingsService::brandFaviconUrl());
        });
    }
}

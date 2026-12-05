<?php

namespace App\Providers;

use App\Facades\SystemSetting;
use App\Services\SystemSettingService;
use Illuminate\Support\ServiceProvider;

/** Binds the legacy SystemSettingService. */
class SystemSettingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Register service
        $this->app->singleton(SystemSettingService::class, function ($app) {
            return new SystemSettingService;
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}

// Add to config/app.php in the 'providers' array:
// \App\Providers\SystemSettingServiceProvider::class,

// Add to config/app.php in the 'aliases' array:
// 'SystemSetting' => \App\Facades\SystemSetting::class,

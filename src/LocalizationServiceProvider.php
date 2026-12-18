<?php

namespace Torann\Localization;

use Illuminate\Support\ServiceProvider;

class LocalizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/localization.php',
            'localization',
        );

        $this->app->singleton(LocaleManager::class, function ($app) {
            return new LocaleManager(
                $app->config->get('localization', []),
                (string) $app->config->get('app.locale'),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/localization.php' => config_path('localization.php'),
            ], 'config');
        }
    }
}

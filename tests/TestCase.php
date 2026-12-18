<?php

namespace Torann\Localization\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Torann\Localization\LocalizationServiceProvider;

abstract class TestCase extends Orchestra
{
    /**
     * @param \Illuminate\Foundation\Application $app
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app)
    {
        return [
            LocalizationServiceProvider::class,
        ];
    }

    /**
     * Query-parameter tests are the default. Host and subdomain tests opt
     * into those drivers themselves.
     *
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app)
    {
        $app['config']->set('app.locale', 'en');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('localization.url_driver', 'query');
    }
}

<?php

namespace Helori\LaravelAnalytics\Tests;

use Helori\LaravelAnalytics\AnalyticsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    const BOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    protected function getPackageProviders($app)
    {
        return [AnalyticsServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.timezone', 'Europe/Paris');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('analytics.api.token', 'secret-token');
        // No CSRF check in tests
        $app['config']->set('analytics.confirm.middleware', []);
    }

    protected function defineRoutes($router)
    {
        Route::middleware('analytics')->get('/page', fn() => 'page');
        Route::middleware('analytics')->get('/missing', fn() => abort(404));
    }
}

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

        // SQLite in memory by default; TEST_DB_DRIVER=pgsql|mysql|mariadb runs the suite on a real server
        // (TEST_DB_HOST, TEST_DB_PORT, TEST_DB_DATABASE, TEST_DB_USERNAME, TEST_DB_PASSWORD)
        if($driver = env('TEST_DB_DRIVER')){
            $app['config']->set('database.connections.testing', array_merge($app['config']->get("database.connections.$driver"), [
                'host' => env('TEST_DB_HOST', '127.0.0.1'),
                'port' => env('TEST_DB_PORT', $driver === 'pgsql' ? 5432 : 3306),
                'database' => env('TEST_DB_DATABASE', 'packages_test'),
                'username' => env('TEST_DB_USERNAME', 'root'),
                'password' => env('TEST_DB_PASSWORD', ''),
            ]));
        }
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

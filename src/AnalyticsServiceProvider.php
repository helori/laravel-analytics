<?php

namespace Helori\LaravelAnalytics;

use Helori\LaravelAnalytics\Http\Middleware\TrackVisit;
use Helori\LaravelAnalytics\Models\Visit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Support\ServiceProvider;

class AnalyticsServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/analytics.php', 'analytics');
    }

    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/routes.php');

        // Pages to count: Route::middleware('analytics')
        $this->app['router']->aliasMiddleware('analytics', TrackVisit::class);

        // Read or written by the page's JavaScript: a plain UUID, and the refusal to be counted
        EncryptCookies::except([config('analytics.visit_cookie'), config('analytics.opt_out_cookie')]);

        $this->publishes([
            __DIR__.'/../config/analytics.php' => config_path('analytics.php'),
        ], 'analytics-config');

        $this->publishes([
            __DIR__.'/../resources/js/analytics.js' => resource_path('js/vendor/analytics.js'),
        ], 'analytics-js');

        $this->callAfterResolving(Schedule::class, function(Schedule $schedule){
            if(!config('analytics.schedule')){
                return;
            }
            // Visits older than the retention period
            $schedule->command('model:prune', ['--model' => [Visit::class]])->daily()->at('04:30');
        });
    }
}

<?php

namespace Helori\LaravelAnalytics\Tests;

use Helori\LaravelAnalytics\Models\Visit;
use Helori\LaravelAnalytics\Period;
use Helori\LaravelAnalytics\Stats;
use Helori\LaravelAnalytics\Tracker;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * An app's own visit model, and its own middleware adding its data to the visit
 */
class AppVisit extends Visit
{
    public function isTagged(): bool
    {
        return $this->campaign !== null;
    }
}

class TrackAppVisit
{
    public function handle(Request $request, $next)
    {
        $response = $next($request);
        if($visit = Tracker::track($request, $response)){
            $visit->campaign ??= 'set-by-the-app';
            $visit->save();
        }
        return $response;
    }
}

class CustomModelTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('analytics.model', AppVisit::class);
        $app['config']->set('analytics.exclude_authenticated', false);
    }

    protected function defineRoutes($router)
    {
        Route::get('/app-page', fn() => 'page')->middleware(TrackAppVisit::class);
    }

    public function test_tracking_confirmation_stats_and_pruning_use_the_app_model(): void
    {
        $response = $this->withHeaders(['User-Agent' => self::BROWSER])->get('/app-page')->assertOk();

        $visit = AppVisit::sole();
        $this->assertTrue($visit->isTagged());
        $this->assertSame(1, $visit->pageviews);
        $response->assertCookie('analytics_visit', $visit->token, encrypted: false);

        $this->withUnencryptedCookies(['analytics_visit' => $visit->token])->post('/analytics/confirm')->assertNoContent();
        $this->assertNotNull($visit->fresh()->confirmed_at);

        $this->assertInstanceOf(AppVisit::class, (new Stats(Period::lastDays(30)))->visits()->first());
        $this->assertSame(1, (new Stats(Period::lastDays(30)))->totals()['visits']);

        $commands = collect(app(Schedule::class)->events())->map->command->implode("\n");
        $this->assertStringContainsString('AppVisit', $commands);
    }

    public function test_logged_in_users_are_counted_when_the_app_says_so(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]))
            ->withHeaders(['User-Agent' => self::BROWSER])
            ->get('/app-page');

        $this->assertSame(1, AppVisit::count());
    }

    public function test_rolling_back_keeps_an_app_table_and_drops_the_package_one(): void
    {
        $migration = require __DIR__.'/../database/migrations/2026_12_02_100000_create_analytics_visits_table.php';

        // An app's table: the package's columns and its own
        config(['analytics.table' => 'app_visits']);
        Schema::create('app_visits', function(Blueprint $table){
            $table->id();
            $table->uuid('token')->unique();
            $table->string('ip')->nullable();
        });
        DB::table('app_visits')->insert(['token' => fake()->uuid(), 'ip' => '127.0.0.1']);

        $migration->up();
        $migration->down();
        $this->assertSame(1, DB::table('app_visits')->count());
        Schema::drop('app_visits');

        // The package's own table
        config(['analytics.table' => 'analytics_visits']);
        $migration->down();
        $this->assertFalse(Schema::hasTable('analytics_visits'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('analytics_visits'));
    }

    public function test_a_page_that_is_not_counted_gives_no_visit(): void
    {
        $this->withHeaders(['User-Agent' => self::BOT])->get('/app-page')->assertOk();

        $this->assertSame(0, AppVisit::count());
    }
}

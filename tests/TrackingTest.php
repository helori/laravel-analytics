<?php

namespace Helori\LaravelAnalytics\Tests;

use Helori\LaravelAnalytics\Models\Visit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Auth\User;

class TrackingTest extends TestCase
{
    protected function page(string $uri = '/page', array $headers = [], array $cookies = [])
    {
        return $this->withUnencryptedCookies($cookies)
            ->withHeaders($headers + ['User-Agent' => self::BROWSER])
            ->get($uri);
    }

    public function test_a_browser_page_creates_an_unconfirmed_visit_and_its_cookie(): void
    {
        $response = $this->page('/page?utm_source=newsletter&utm_campaign=lancement')->assertOk();

        $visit = Visit::sole();
        $response->assertCookie('analytics_visit', $visit->token, encrypted: false);
        $this->assertNull($visit->confirmed_at);
        $this->assertSame(1, $visit->pageviews);
        $this->assertSame('/page', $visit->entry_path);
        $this->assertSame('newsletter', $visit->source);
        $this->assertSame('lancement', $visit->campaign);
        $this->assertSame('desktop', $visit->device_type);
        $this->assertSame('Chrome', $visit->client_name);
        $this->assertSame(64, strlen($visit->visitor_id));
    }

    public function test_the_next_pages_extend_the_same_visit(): void
    {
        $this->page();
        $visit = Visit::sole();

        $this->page('/page', cookies: ['analytics_visit' => $visit->token]);

        $this->assertSame(2, Visit::sole()->pageviews);
    }

    public function test_a_visit_ends_after_the_timeout(): void
    {
        $this->page();
        $visit = Visit::sole();
        $this->travel(31)->minutes();

        $this->page('/page', cookies: ['analytics_visit' => $visit->token]);

        $this->assertSame(2, Visit::count());
    }

    public function test_the_source_comes_from_the_referrer(): void
    {
        $this->page('/page', ['Referer' => 'https://www.google.fr/search?q=x']);
        $this->page('/page', ['Referer' => 'https://www.blog-ami.fr/article'], ['analytics_visit' => 'none']);

        $this->assertSame(['google', null], Visit::orderBy('id')->pluck('source')->all());
        $this->assertSame(['google.fr', 'blog-ami.fr'], Visit::orderBy('id')->pluck('referrer_host')->all());
    }

    public function test_bots_refusals_and_logged_in_users_are_not_counted(): void
    {
        $this->page('/page', ['User-Agent' => self::BOT]);
        $this->page('/page', ['User-Agent' => '']);
        $this->page('/page', cookies: ['analytics_opt_out' => '1']);
        $this->page('/page', ['Sec-GPC' => '1']);
        $this->page('/missing')->assertNotFound();
        $this->actingAs((new User)->forceFill(['id' => 1]))->page();

        $this->assertSame(0, Visit::count());
    }

    public function test_the_page_javascript_confirms_the_visit(): void
    {
        $this->page();
        $visit = Visit::sole();

        $this->withUnencryptedCookies(['analytics_visit' => $visit->token])
            ->post('/analytics/confirm')
            ->assertNoContent();

        $this->assertNotNull($visit->fresh()->confirmed_at);
    }

    public function test_confirming_without_a_visit_does_nothing(): void
    {
        $this->post('/analytics/confirm')->assertNoContent();
        $this->withUnencryptedCookies(['analytics_visit' => 'not-a-uuid'])->post('/analytics/confirm')->assertNoContent();
        $this->assertSame(0, Visit::count());
    }

    public function test_old_visits_are_pruned_every_day(): void
    {
        Visit::create(['token' => fake()->uuid(), 'visitor_id' => 'a', 'started_at' => now()->subMonths(26), 'last_seen_at' => now()->subMonths(26)]);
        Visit::create(['token' => fake()->uuid(), 'visitor_id' => 'b', 'started_at' => now()->subMonths(24), 'last_seen_at' => now()->subMonths(24)]);

        $commands = collect(app(Schedule::class)->events())->map->command->implode("\n");
        $this->assertStringContainsString('model:prune', $commands);

        $this->artisan('model:prune', ['--model' => [Visit::class]])->assertSuccessful();
        $this->assertSame(['b'], Visit::pluck('visitor_id')->all());
    }
}

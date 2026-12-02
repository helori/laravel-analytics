<?php

namespace Helori\LaravelAnalytics\Tests;

use Carbon\Carbon;
use Helori\LaravelAnalytics\Models\Visit;

class ApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 12:00:00', 'Europe/Paris'));
    }

    protected function api(string $path, array $query = [], ?string $token = 'secret-token')
    {
        $headers = $token ? ['Authorization' => 'Bearer '.$token] : [];
        return $this->getJson('/api/analytics/'.$path.($query ? '?'.http_build_query($query) : ''), $headers);
    }

    protected function visit(string $startedAt, array $attributes = []): Visit
    {
        return Visit::create($attributes + [
            'token' => fake()->uuid(),
            'visitor_id' => fake()->sha256(),
            'started_at' => Carbon::parse($startedAt, 'Europe/Paris'),
            'last_seen_at' => Carbon::parse($startedAt, 'Europe/Paris'),
            'confirmed_at' => Carbon::parse($startedAt, 'Europe/Paris'),
            'pageviews' => 1,
        ]);
    }

    public function test_api_does_not_exist_without_a_token_and_refuses_a_wrong_one(): void
    {
        $this->api('summary', token: null)->assertUnauthorized();
        $this->api('summary', token: 'wrong')->assertUnauthorized();

        config(['analytics.api.token' => null]);
        $this->api('summary')->assertNotFound();
    }

    public function test_summary_counts_confirmed_visits_per_day(): void
    {
        $this->visit('2026-12-01 09:00', ['visitor_id' => 'alice', 'pageviews' => 3, 'last_seen_at' => Carbon::parse('2026-12-01 09:02', 'Europe/Paris')]);
        $this->visit('2026-12-01 18:00', ['visitor_id' => 'alice']);
        $this->visit('2026-12-02 00:30', ['visitor_id' => 'bob']); // Paris day, 23:30 UTC the day before
        $this->visit('2026-12-02 10:00', ['confirmed_at' => null]); // bot posing as a browser
        $this->visit('2026-11-01 10:00'); // out of the period

        $response = $this->api('summary', ['from' => '2026-11-30', 'to' => '2026-12-02'])->assertOk();

        $response->assertJsonPath('from', '2026-11-30')
            ->assertJsonPath('to', '2026-12-02')
            ->assertJsonPath('unit', 'day')
            ->assertJsonPath('totals', ['visits' => 3, 'visitors' => 2, 'pageviews' => 5, 'pages_per_visit' => 1.67, 'duration' => 120, 'unconfirmed' => 1])
            ->assertJsonPath('series.labels', ['2026-11-30', '2026-12-01', '2026-12-02'])
            ->assertJsonPath('series.visits', [0, 2, 1])
            ->assertJsonPath('series.visitors', [0, 1, 1])
            ->assertJsonPath('series.pageviews', [0, 4, 1])
            ->assertJsonPath('series.pages_per_visit', [0, 2, 1])
            ->assertJsonPath('series.duration', [0, 120, 0])
            ->assertJsonPath('app.timezone', 'Europe/Paris');
    }

    public function test_summary_defaults_to_the_last_30_days_and_goes_weekly_beyond_4_months(): void
    {
        $this->api('summary')->assertJsonPath('from', '2026-11-03')->assertJsonPath('to', '2026-12-02')->assertJsonCount(30, 'series.labels');

        $this->visit('2026-12-02 10:00');
        $this->visit('2026-11-30 10:00'); // Monday
        $this->visit('2026-11-29 10:00'); // Sunday: the week before
        $response = $this->api('summary', ['from' => '2026-06-01', 'to' => '2026-12-02'])->assertJsonPath('unit', 'week');
        $labels = $response->json('series.labels');
        $this->assertSame('2026-06-01', $labels[0]);
        $this->assertSame('2026-11-30', end($labels));
        $this->assertSame([1, 2], array_slice($response->json('series.visits'), -2));
    }

    public function test_breakdown_ranks_a_dimension(): void
    {
        $this->visit('2026-12-01 10:00', ['source' => 'google', 'referrer_host' => 'google.fr']);
        $this->visit('2026-12-01 11:00', ['source' => 'google', 'referrer_host' => 'google.com']);
        $this->visit('2026-12-01 12:00', ['referrer_host' => 'blog-ami.fr']);
        $this->visit('2026-12-01 13:00');

        $this->api('breakdown', ['dimension' => 'source'])
            ->assertOk()
            ->assertJsonPath('dimension', 'source')
            ->assertJsonPath('items.0', ['label' => 'google', 'count' => 2])
            ->assertJsonCount(3, 'items');

        $this->api('breakdown', ['dimension' => 'referrer', 'limit' => 1])->assertJsonCount(1, 'items');
    }

    public function test_breakdown_rejects_an_unknown_dimension(): void
    {
        $this->api('breakdown', ['dimension' => 'visitor_id'])->assertStatus(422);
        $this->api('breakdown')->assertStatus(422);
    }

    public function test_a_reversed_period_is_rejected(): void
    {
        $this->api('summary', ['from' => '2026-12-02', 'to' => '2026-12-01'])->assertStatus(422);
    }

    public function test_summary_can_include_rankings(): void
    {
        $this->visit('2026-12-02 09:00', ['source' => 'google']);
        $this->visit('2026-12-02 10:00', ['source' => 'google', 'entry_path' => '/a']);
        $this->visit('2026-12-02 11:00', ['entry_path' => '/a']);

        $this->api('summary', ['from' => '2026-12-02', 'to' => '2026-12-02', 'breakdowns' => 'source,entry_path', 'limit' => 1])
            ->assertOk()
            ->assertJsonPath('totals.visits', 3)
            ->assertJsonPath('breakdowns.source', [['label' => 'google', 'count' => 2]])
            ->assertJsonPath('breakdowns.entry_path', [['label' => '/a', 'count' => 2]]);

        $this->api('summary')->assertJsonMissingPath('breakdowns');
        $this->api('summary', ['breakdowns' => 'nope'])->assertUnprocessable();
    }
}

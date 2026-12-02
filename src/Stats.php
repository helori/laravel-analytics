<?php

namespace Helori\LaravelAnalytics;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Statistics of a period: only the visits confirmed by the page's JavaScript
 * (see Tracker::confirm), neither bots nor logged-in users.
 * Used by the API, and by the apps' own dashboards.
 */
class Stats
{
    /**
     * Dimensions a breakdown can be asked for: name => SQL expression
     */
    const DIMENSIONS = [
        // Tagged link (utm_source, ref), search engine or social network, else the site the visit came from
        'source' => 'COALESCE(source, referrer_host)',
        'referrer' => 'referrer_host',
        'campaign' => 'campaign',
        'entry_path' => 'entry_path',
        'device' => 'device_type',
        'os' => 'os_name',
        'browser' => 'client_name',
    ];

    public function __construct(public Period $period)
    {
    }

    /**
     * The confirmed visits of the period
     */
    public function visits(): Builder
    {
        return Tracker::model()::confirmed()->whereBetween('started_at', [$this->period->from, $this->period->to]);
    }

    /**
     * SQL expression of a visit's duration in seconds: from its first page to its last one.
     * The time spent on the last page is unknown, so a one-page visit lasts 0 s.
     */
    public static function durationExpression(string $driver): string
    {
        return match($driver){
            'pgsql' => 'EXTRACT(EPOCH FROM (last_seen_at - started_at))',
            'mysql', 'mariadb' => 'TIMESTAMPDIFF(SECOND, started_at, last_seen_at)',
            'sqlite' => "(julianday(last_seen_at) - julianday(started_at)) * 86400",
            default => throw new \RuntimeException("Unsupported database driver: $driver"),
        };
    }

    /**
     * The confirmed visits of the period that saw more than one page: the only ones with a known duration
     */
    protected function timedVisits(): Builder
    {
        return $this->visits()->where('pageviews', '>', 1);
    }

    protected function averageDuration(): string
    {
        return 'AVG('.self::durationExpression($this->visits()->getConnection()->getDriverName()).')';
    }

    /**
     * visits, visitors (distinct each day: the visitor hash changes every day), pageviews,
     * pages_per_visit, duration (average seconds of the visits that saw more than one page),
     * and unconfirmed: visits recorded but never confirmed, bots posing as browsers
     */
    public function totals(): array
    {
        $totals = $this->visits()
            ->selectRaw('COUNT(*) as visits, COUNT(DISTINCT visitor_id) as visitors, SUM(pageviews) as pageviews')
            ->first();
        $duration = $this->timedVisits()->selectRaw($this->averageDuration().' as v')->value('v');

        return [
            'visits' => (int) $totals->visits,
            'visitors' => (int) $totals->visitors,
            'pageviews' => (int) $totals->pageviews,
            'pages_per_visit' => $totals->visits ? round($totals->pageviews / $totals->visits, 2) : 0,
            'duration' => round((float) $duration),
            'unconfirmed' => Tracker::model()::whereNull('confirmed_at')->whereBetween('started_at', [$this->period->from, $this->period->to])->count(),
        ];
    }

    /**
     * Per day (or week): visits, visitors, pageviews, pages_per_visit,
     * duration (average seconds of the visits that saw more than one page)
     */
    public function series(): array
    {
        return [
            'labels' => $this->period->buckets(),
            'visits' => $this->period->series($this->visits(), 'started_at'),
            'visitors' => $this->period->series($this->visits(), 'started_at', 'COUNT(DISTINCT visitor_id)'),
            'pageviews' => $this->period->series($this->visits(), 'started_at', 'SUM(pageviews)'),
            'pages_per_visit' => $this->period->series($this->visits(), 'started_at', 'AVG(pageviews)', 2),
            'duration' => $this->period->series($this->timedVisits(), 'started_at', $this->averageDuration(), 0),
        ];
    }

    /**
     * Ranking of a dimension (see DIMENSIONS): [{label, count}], label null when unknown
     */
    public function breakdown(string $dimension, int $limit = 10): Collection
    {
        if(!isset(self::DIMENSIONS[$dimension])){
            throw new \InvalidArgumentException("Unknown dimension: $dimension");
        }
        return self::top($this->visits(), self::DIMENSIONS[$dimension], $limit);
    }

    /**
     * Ranking of any SQL expression over a query of visits: [{label, count}]
     */
    public static function top(Builder $query, string $expression, int $limit = 10): Collection
    {
        return $query
            ->selectRaw("$expression as label, COUNT(*) as count")
            ->groupByRaw($expression)
            ->orderByDesc('count')
            ->limit($limit)
            ->get()
            ->map(fn($row) => ['label' => $row->label, 'count' => (int) $row->count]);
    }
}

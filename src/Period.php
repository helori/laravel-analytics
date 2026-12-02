<?php

namespace Helori\LaravelAnalytics;

use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;

/**
 * Period of the statistics, cut into days (into weeks beyond 4 months).
 * Days are the app's days (app.timezone).
 */
class Period
{
    public string $unit;

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        ?string $unit = null,
        // The number of days, when the period is "the last N days"
        public ?int $days = null,
    ){
        $this->unit = $unit ?? ($from->diffInDays($to) > 120 ? 'week' : 'day');
    }

    /**
     * The last N days, today included
     */
    public static function lastDays(int $days): self
    {
        $to = CarbonImmutable::now()->endOfDay();
        return new self($to->subDays($days - 1)->startOfDay(), $to, null, $days);
    }

    /**
     * From a day to another, both included ("Y-m-d" or anything Carbon parses)
     */
    public static function between(string $from, string $to, ?string $unit = null): self
    {
        $timezone = config('app.timezone');
        return new self(
            CarbonImmutable::parse($from, $timezone)->startOfDay(),
            CarbonImmutable::parse($to, $timezone)->endOfDay(),
            $unit,
        );
    }

    /**
     * SQL expression of the bucket ("Y-m-d" of the day, or of the Monday of the week) of a date column
     */
    public function bucket(string $column, string $driver): string
    {
        $week = $this->unit === 'week';

        return match($driver){
            'pgsql' => $week ? "to_char(date_trunc('week', $column), 'YYYY-MM-DD')" : "to_char($column, 'YYYY-MM-DD')",
            'mysql', 'mariadb' => $week ? "DATE_FORMAT(DATE_SUB($column, INTERVAL WEEKDAY($column) DAY), '%Y-%m-%d')" : "DATE_FORMAT($column, '%Y-%m-%d')",
            'sqlite' => $week ? "date($column, '-' || ((CAST(strftime('%w', $column) AS INTEGER) + 6) % 7) || ' days')" : "strftime('%Y-%m-%d', $column)",
            default => throw new \RuntimeException("Unsupported database driver: $driver"),
        };
    }

    /**
     * Every bucket of the period, so that days without visits are 0
     */
    public function buckets(): array
    {
        $start = $this->unit === 'week' ? $this->from->startOfWeek() : $this->from;
        $step = $this->unit === 'week' ? '1 week' : '1 day';
        return collect(CarbonPeriod::create($start, $step, $this->to))
            ->map(fn($d) => $d->format('Y-m-d'))
            ->all();
    }

    /**
     * One aggregate per bucket, over every bucket of the period (0 when a bucket has no row).
     * Integers, or floats rounded to $decimals when given.
     */
    public function series(Builder $query, string $column, string $aggregate = 'COUNT(*)', ?int $decimals = null): array
    {
        $bucket = $this->bucket($column, $query->getConnection()->getDriverName());
        $values = $query->reorder()
            ->selectRaw("$bucket as b, $aggregate as v")
            ->groupByRaw($bucket)
            ->pluck('v', 'b');
        return array_map(
            fn($b) => $decimals === null ? (int) ($values[$b] ?? 0) : round((float) ($values[$b] ?? 0), $decimals),
            $this->buckets(),
        );
    }
}

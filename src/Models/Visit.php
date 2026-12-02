<?php

namespace Helori\LaravelAnalytics\Models;

use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    use MassPrunable;

    public $timestamps = false;
    protected $guarded = [];

    protected $casts = [
        'started_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'pageviews' => 'integer',
    ];

    public function getTable()
    {
        return config('analytics.table');
    }

    public function getConnectionName()
    {
        return config('analytics.connection');
    }

    /**
     * The visits the statistics count: their page ran its JavaScript (see Tracker::confirm)
     */
    public function scopeConfirmed($query)
    {
        return $query->whereNotNull('confirmed_at');
    }

    /**
     * Visits deleted by model:prune (scheduled every day by the package)
     */
    public function prunable()
    {
        return static::where('started_at', '<', now()->subMonths((int) config('analytics.retention_months')));
    }
}

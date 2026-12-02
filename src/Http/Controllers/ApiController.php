<?php

namespace Helori\LaravelAnalytics\Http\Controllers;

use Helori\LaravelAnalytics\Period;
use Helori\LaravelAnalytics\Stats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class ApiController extends Controller
{
    /**
     * Totals and visits / visitors per day (per week beyond 4 months).
     * ?from=2026-11-01&to=2026-11-30&unit=day|week, default: the last 30 days.
     */
    public function summary(Request $request): JsonResponse
    {
        // Rankings to add, so that a dashboard needs a single request: ?breakdowns=source,entry_path&limit=5
        $request->validate([
            'breakdowns' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $dimensions = $request->filled('breakdowns')
            ? array_values(array_unique(array_map('trim', explode(',', $request->input('breakdowns')))))
            : [];
        $unknown = array_diff($dimensions, array_keys(Stats::DIMENSIONS));
        if($unknown){
            return response()->json([
                'message' => 'Unknown dimensions: '.implode(', ', $unknown),
                'dimensions' => array_keys(Stats::DIMENSIONS),
            ], 422);
        }

        $stats = new Stats($this->period($request));
        $limit = (int) $request->input('limit', 10);

        return response()->json([
            'app' => [
                'name' => config('app.name'),
                'env' => config('app.env'),
                'url' => config('app.url'),
                'timezone' => config('app.timezone'),
            ],
            ...$this->serializePeriod($stats->period),
            'totals' => $stats->totals(),
            'series' => $stats->series(),
        ] + ($dimensions ? [
            'breakdowns' => collect($dimensions)->mapWithKeys(fn($d) => [$d => $stats->breakdown($d, $limit)])->all(),
        ] : []));
    }

    /**
     * Ranking of a dimension: ?dimension=source&limit=10 (plus from, to).
     * Dimensions: source, referrer, campaign, entry_path, device, os, browser.
     */
    public function breakdown(Request $request): JsonResponse
    {
        $request->validate([
            'dimension' => ['required', Rule::in(array_keys(Stats::DIMENSIONS))],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $stats = new Stats($this->period($request));

        return response()->json([
            ...$this->serializePeriod($stats->period),
            'dimension' => $request->input('dimension'),
            'items' => $stats->breakdown($request->input('dimension'), (int) $request->input('limit', 10)),
        ]);
    }

    protected function period(Request $request): Period
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'unit' => ['nullable', Rule::in(['day', 'week'])],
        ]);

        if(!$request->filled('from') && !$request->filled('to')){
            $period = Period::lastDays(30);
            return $request->filled('unit') ? new Period($period->from, $period->to, $request->input('unit'), 30) : $period;
        }

        $to = $request->input('to', now()->toDateString());
        $from = $request->input('from', now()->subDays(29)->toDateString());
        $period = Period::between($from, $to, $request->input('unit'));

        if($period->from->gt($period->to)){
            abort(response()->json(['message' => '"from" must be before "to".'], 422));
        }

        return $period;
    }

    protected function serializePeriod(Period $period): array
    {
        return [
            'from' => $period->from->toDateString(),
            'to' => $period->to->toDateString(),
            'unit' => $period->unit,
        ];
    }
}

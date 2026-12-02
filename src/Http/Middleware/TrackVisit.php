<?php

namespace Helori\LaravelAnalytics\Http\Middleware;

use Closure;
use Helori\LaravelAnalytics\Tracker;
use Illuminate\Http\Request;

/**
 * Records the pages seen by visitors (not bots, not logged-in users, not visitors who refused).
 * Registered as the "analytics" route middleware.
 */
class TrackVisit
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        try{
            Tracker::track($request, $response);
        }catch(\Throwable $e){
            // Tracking never breaks a page
            report($e);
        }

        return $response;
    }
}

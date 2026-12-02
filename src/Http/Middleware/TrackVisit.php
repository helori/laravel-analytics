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

        if(!$request->isMethod('get') || $response->getStatusCode() !== 200 || Tracker::optedOut($request)){
            return $response;
        }
        if(config('analytics.exclude_authenticated') && $request->user()){
            return $response;
        }

        try{
            $visit = Tracker::visit($request);
            if(!$visit){
                return $response;
            }

            $visit->last_seen_at = now();
            $visit->pageviews++;
            $visit->save();

            // Readable by the page's JavaScript, which confirms the visit (resources/js/analytics.js)
            $response->headers->setCookie(cookie(Tracker::visitCookie(), $visit->token, Tracker::timeoutMinutes(), httpOnly: false, sameSite: 'lax'));
        }catch(\Throwable $e){
            // Tracking never breaks a page
            report($e);
        }

        return $response;
    }
}

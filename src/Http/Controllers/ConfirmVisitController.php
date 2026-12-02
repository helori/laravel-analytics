<?php

namespace Helori\LaravelAnalytics\Http\Controllers;

use Helori\LaravelAnalytics\Tracker;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Called by the page's JavaScript once loaded: the visit comes from a browser,
 * it now counts in the statistics.
 */
class ConfirmVisitController extends Controller
{
    public function __invoke(Request $request)
    {
        $visit = Tracker::currentVisit($request);
        if($visit){
            Tracker::confirm($visit);
            $visit->save();
        }
        return response()->noContent();
    }
}

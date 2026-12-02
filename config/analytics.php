<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    */
    'connection' => env('ANALYTICS_DB_CONNECTION'),

    'table' => 'analytics_visits',

    // Model of a visit: a subclass of Helori\LaravelAnalytics\Models\Visit lets an app
    // add its own columns and relations to the visits (see "Extending the visits" in the README)
    'model' => Helori\LaravelAnalytics\Models\Visit::class,

    // Visits older than this are deleted every day (the CNIL allows 25 months at most
    // for audience measurement without consent)
    'retention_months' => env('ANALYTICS_RETENTION_MONTHS', 25),

    /*
    |--------------------------------------------------------------------------
    | Visits
    |--------------------------------------------------------------------------
    */

    // A visit ends after this many minutes without a page
    'timeout_minutes' => 30,

    // Cookie of the current visit: a plain UUID, read by the page's JavaScript
    'visit_cookie' => env('ANALYTICS_VISIT_COOKIE', 'analytics_visit'),

    // Cookie set by the visitor who refuses to be counted (see resources/js/analytics.js)
    'opt_out_cookie' => env('ANALYTICS_OPT_OUT_COOKIE', 'analytics_opt_out'),

    // Logged-in users (the admins, usually) are not counted
    'exclude_authenticated' => true,

    // Route the page's JavaScript calls to confirm the visit
    'confirm' => [
        'path' => env('ANALYTICS_CONFIRM_PATH', 'analytics/confirm'),
        'middleware' => ['web', 'throttle:60,1'],
    ],

    // Registers model:prune for the visits, every day
    'schedule' => env('ANALYTICS_SCHEDULE', true),

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    | Read by a dashboard or another service with the header "Authorization: Bearer <token>".
    | Falls back to MONITORING_TOKEN, so that an app also using
    | helori/laravel-monitoring needs a single token for both APIs.
    | Without a token, the routes answer 404.
    */
    'api' => [
        'token' => env('ANALYTICS_TOKEN', env('MONITORING_TOKEN')),
        'prefix' => env('ANALYTICS_API_PREFIX', 'api/analytics'),
        'middleware' => ['throttle:60,1'],
    ],

];

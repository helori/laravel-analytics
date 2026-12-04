# Laravel Analytics

Privacy-friendly visit analytics for Laravel. No UI: build your own dashboard on `Stats`, or read the statistics from another service through a token-protected JSON API.

- **No IP stored.** A visitor is a hash of the IP, the browser, the day and the app key: enough to count the distinct visitors of a day, not to identify anyone.
- **Bots set aside.** Declared bots (DeviceDetector) are not recorded. The others leave without a gesture: a visit only counts once the visitor interacts with the page (mouse move, touch or click, wheel, key), which the page's script reports, and automated browsers (`navigator.webdriver`) don't confirm. Unconfirmed visits are reported apart.
- **Opt-out.** A refusal cookie set by the page, and the browser's Global Privacy Control (`Sec-GPC`), are respected. Logged-in users are not counted.
- **Retention.** Visits older than 25 months are pruned every day (the CNIL's limit for audience measurement without consent).

Works with Postgres, MySQL/MariaDB and SQLite.

A visit is delimited by its own cookie, extended on every page and ended after 30 minutes without one. It records its entry page, its source (`utm_source`, `ref`, or the search engine / social network it came from), its campaign (`utm_campaign`), the site it came from, the device, the system and the browser.

## Installation

```bash
composer require helori/laravel-analytics
php artisan migrate
```

If the app already has an `analytics_visits` table with the same schema, the migration keeps it and its data.

Count the pages with the `analytics` middleware:

```php
Route::middleware('analytics')->group(function(){
    Route::get('/', HomeController::class);
});
```

Then confirm the visit from the page's JavaScript:

```js
import { confirmVisit } from '../../vendor/helori/laravel-analytics/resources/js/analytics.js';

confirmVisit();
```

On the visitor's first gesture (the mouse or a pen moving, a touch or a click, the wheel, a key; only those made by the person, `event.isTrusted`), it posts to `/analytics/confirm` with the CSRF token of `<meta name="csrf-token">`, once per visit. Headless browsers that run the page's script without a gesture are not counted; neither is a person who leaves without touching anything. To confirm as soon as the script runs, as before 0.2, use `configureAnalytics({ confirmOn: 'load' })`. To let visitors refuse, use `setStatsRefused(true|false)` and `statsRefused()` from the same module.

The package registers `model:prune` for the visits in the scheduler (daily, 04:30): the app's `schedule:run` cron must be running. Set `ANALYTICS_SCHEDULE=false` to schedule it yourself.

## Configuration

```bash
php artisan vendor:publish --tag=analytics-config
```

| Key | Env | Default |
|---|---|---|
| `connection` | `ANALYTICS_DB_CONNECTION` | default connection |
| `table` | | `analytics_visits` |
| `model` | | `Helori\LaravelAnalytics\Models\Visit` |
| `retention_months` | `ANALYTICS_RETENTION_MONTHS` | 25 |
| `timeout_minutes` | | 30 |
| `visit_cookie` | `ANALYTICS_VISIT_COOKIE` | `analytics_visit` |
| `opt_out_cookie` | `ANALYTICS_OPT_OUT_COOKIE` | `analytics_opt_out` |
| `exclude_authenticated` | | true |
| `confirm.path` | `ANALYTICS_CONFIRM_PATH` | `analytics/confirm` |
| `api.token` | `ANALYTICS_TOKEN` | `MONITORING_TOKEN`, see below |
| `api.prefix` | `ANALYTICS_API_PREFIX` | `api/analytics` |

When the cookies or the confirmation path are not the defaults, tell the JavaScript:

```js
import { configureAnalytics, confirmVisit } from '…/analytics.js';

configureAnalytics({ visitCookie: 'my_visit', optOutCookie: 'my_no_stats', confirmUrl: '/visit' });
confirmVisit();
```

The device detection rules are kept in the app's default cache store: use a persistent one (`file`, `database`, `redis`…), not `array`, or each new visit parses them again (about half a second).

## Extending the visits

An app can keep more about its visits (its own columns, relations) with a subclass of the visit model:

```php
// config/analytics.php
'model' => App\Models\WebsiteVisit::class,

class WebsiteVisit extends \Helori\LaravelAnalytics\Models\Visit
{
    // Added to the package's casts, not replacing them
    protected function casts(): array
    {
        return ['user_id' => 'integer'];
    }
}
```

Tracking, confirmation, statistics, the API and the pruning all use it. To fill its columns, track the pages with your own middleware instead of `analytics`: `Tracker::track()` does what the `analytics` middleware does and returns the visit, or `null` when the page is not counted.

```php
public function handle(Request $request, Closure $next)
{
    $response = $next($request);

    if($visit = Tracker::track($request, $response)){
        $visit->user_id ??= $request->user()?->id;
        $visit->save();
    }

    return $response;
}
```

Set `exclude_authenticated` to `false` to count the logged-in users too.

The table can be one the app already has, given by `table`: the package's migration leaves an existing table untouched, it must have the package's columns (see the migration) and may have more. Migrations of later versions only add columns to the configured table, and skip the ones it already has. Rolling back the package's migration never drops a table that has columns of its own: only the table the package created.

## In the app's dashboard

```php
use Helori\LaravelAnalytics\Period;
use Helori\LaravelAnalytics\Stats;

$stats = new Stats(Period::lastDays(30));   // or Period::between('2026-11-01', '2026-11-30')

$stats->totals();               // visits, visitors, pageviews, unconfirmed
$stats->series();               // labels, visits, visitors per day (per week beyond 4 months)
$stats->breakdown('source');    // [{label, count}]: source, referrer, campaign, entry_path, device, os, browser

// Any ranking over the confirmed visits
Stats::top($stats->visits(), "COALESCE(client_name, 'Unknown')", 6);
```

The expression given to `Stats::top()` is raw SQL, grouped and ranked as is: keep it to portable SQL (`COALESCE`, `LOWER`, column names…), and never build it from user input.

## API

Every request carries `Authorization: Bearer <token>`. Without a token configured the routes answer 404. Periods are days of the app's timezone; default: the last 30 days.

The token is `ANALYTICS_TOKEN`, any long random string:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

When it is not set, `MONITORING_TOKEN` is used: an app that also installs [helori/laravel-monitoring](https://github.com/helori/laravel-monitoring) needs a single token for both APIs.

### `GET /api/analytics/summary?from=2026-11-01&to=2026-11-30&unit=day|week`

```json
{
  "app": {"name": "My App", "env": "production", "url": "https://example.com", "timezone": "Europe/Paris"},
  "from": "2026-11-01", "to": "2026-11-30", "unit": "day",
  "totals": {"visits": 1200, "visitors": 950, "pageviews": 3100, "pages_per_visit": 2.58, "duration": 154, "unconfirmed": 340},
  "series": {
    "labels": ["2026-11-01", "…"],
    "visits": [40, "…"], "visitors": [32, "…"], "pageviews": [101, "…"],
    "pages_per_visit": [2.53, "…"], "duration": [148, "…"]
  }
}
```

`visitors` counts distinct visitors each day: the hash changes every day, so a visitor coming back on another day counts again.

`duration` is the average time, in seconds, from the first page of a visit to its last one, over the visits that saw more than one page: the time spent on the last page is unknown, so a one-page visit has no duration and would only pull the average towards 0.

With `breakdowns=source,entry_path` (and `limit`, 10 by default), the answer also holds those rankings under `breakdowns`, as `/breakdown` gives them: a dashboard needs a single request.

### `GET /api/analytics/breakdown?dimension=source&limit=10`

Plus `from` and `to`. Dimensions: `source` (falls back to the referring site), `referrer`, `campaign`, `entry_path`, `device`, `os`, `browser`. A `null` label means unknown (direct access for `source`).

```json
{"from": "…", "to": "…", "unit": "day", "dimension": "source", "items": [{"label": "google", "count": 420}, {"label": null, "count": 300}]}
```

## Tests

```bash
composer install
composer test   # SQLite in memory

# On a real server: an empty database, dropped and recreated by the tests
TEST_DB_DRIVER=pgsql TEST_DB_DATABASE=packages_test TEST_DB_USERNAME=postgres composer test
TEST_DB_DRIVER=mysql TEST_DB_DATABASE=packages_test TEST_DB_USERNAME=root composer test
```

`TEST_DB_HOST`, `TEST_DB_PORT` and `TEST_DB_PASSWORD` are also read.

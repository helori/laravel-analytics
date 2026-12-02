<?php

namespace Helori\LaravelAnalytics;

use DeviceDetector\ClientHints;
use DeviceDetector\Cache\LaravelCache;
use DeviceDetector\DeviceDetector;
use Helori\LaravelAnalytics\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A visit is delimited by its own cookie (30 minutes, extended on every page), not by
 * the session. No IP is stored: the visitor is a hash of the IP, the browser and the
 * day, enough to count the distinct visitors of a day without identifying anyone.
 */
class Tracker
{
    /**
     * Class of the visits (config analytics.model): Visit or a subclass
     *
     * @return class-string<Visit>
     */
    public static function model(): string
    {
        return config('analytics.model') ?: Visit::class;
    }

    public static function visitCookie(): string
    {
        return config('analytics.visit_cookie');
    }

    public static function optOutCookie(): string
    {
        return config('analytics.opt_out_cookie');
    }

    public static function timeoutMinutes(): int
    {
        return (int) config('analytics.timeout_minutes');
    }

    /**
     * The visitor refused to be counted, or their browser asks for it (Global Privacy Control)
     */
    public static function optedOut(Request $request): bool
    {
        return $request->cookie(self::optOutCookie()) === '1' || $request->header('Sec-GPC') === '1';
    }

    public static function currentVisit(Request $request): ?Visit
    {
        $token = $request->cookie(self::visitCookie());
        if(!$token || !Str::isUuid($token)){
            return null;
        }
        return self::model()::where('token', $token)
            ->where('last_seen_at', '>=', now()->subMinutes(self::timeoutMinutes()))
            ->first();
    }

    /**
     * The current visit or a new one; null for a bot
     */
    public static function visit(Request $request): ?Visit
    {
        if($visit = self::currentVisit($request)){
            return $visit;
        }

        $userAgent = (string) $request->userAgent();
        $device = self::device($request, $userAgent);
        if($device === null){
            return null;
        }

        $referrerHost = self::referrerHost($request);

        return self::model()::create([
            'token' => (string) Str::uuid(),
            'visitor_id' => hash('sha256', $request->ip().'|'.$userAgent.'|'.now()->toDateString().'|'.config('app.key')),
            'started_at' => now(),
            'last_seen_at' => now(),
            'pageviews' => 0,
            'entry_path' => Str::limit('/'.ltrim($request->path(), '/'), 250, ''),
            'referrer_host' => $referrerHost,
            'source' => Str::limit((string) ($request->query('utm_source') ?: $request->query('ref') ?: self::sourceFromReferrer($referrerHost)), 100, '') ?: null,
            'campaign' => Str::limit((string) $request->query('utm_campaign'), 100, '') ?: null,
        ] + $device);
    }

    /**
     * Records a page seen by a visitor: the current visit or a new one, extended and saved,
     * and its cookie set on the response. Null when the page is not counted: not a GET
     * answered 200, a visitor who refused, a logged-in user (config exclude_authenticated)
     * or a bot. Used by the "analytics" middleware, and by an app's own middleware
     * that adds its columns to the visit afterwards.
     */
    public static function track(Request $request, Response $response): ?Visit
    {
        if(!$request->isMethod('get') || $response->getStatusCode() !== 200 || self::optedOut($request)){
            return null;
        }
        if(config('analytics.exclude_authenticated') && $request->user()){
            return null;
        }

        $visit = self::visit($request);
        if(!$visit){
            return null;
        }

        $visit->last_seen_at = now();
        $visit->pageviews++;
        $visit->save();

        // Readable by the page's JavaScript, which confirms the visit (resources/js/analytics.js)
        $response->headers->setCookie(cookie(self::visitCookie(), $visit->token, self::timeoutMinutes(), httpOnly: false, sameSite: 'lax'));

        return $visit;
    }

    /**
     * The browser ran the page's JavaScript: the visit counts in the statistics.
     * Bots that hide their user agent seldom run scripts.
     */
    public static function confirm(Visit $visit): void
    {
        $visit->confirmed_at ??= now();
    }

    /**
     * Device, system and browser; null for a bot
     */
    protected static function device(Request $request, string $userAgent): ?array
    {
        if($userAgent === ''){
            return null;
        }
        $dd = new DeviceDetector($userAgent, ClientHints::factory($request->server->all()));
        // Without a cache, the detector parses its YAML rules on every new visit: about 0.5 s,
        // several seconds on a small server, paid by every bot since bots keep no cookie
        $dd->setCache(new LaravelCache());
        $dd->parse();
        if($dd->isBot()){
            return null;
        }
        return [
            'device_type' => Str::limit((string) $dd->getDeviceName(), 30, '') ?: null,
            'os_name' => Str::limit((string) ($dd->getOs('name') ?: ''), 50, '') ?: null,
            'client_name' => Str::limit((string) ($dd->getClient('name') ?: ''), 50, '') ?: null,
        ];
    }

    protected static function referrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->header('referer'), PHP_URL_HOST);
        if(!$host || $host === $request->getHost()){
            return null;
        }
        return Str::limit(preg_replace('/^www\./', '', strtolower($host)), 250, '');
    }

    /**
     * "google", "facebook"… from the site the visitor came from, when the link is not tagged
     */
    protected static function sourceFromReferrer(?string $host): ?string
    {
        if(!$host){
            return null;
        }
        foreach(['google', 'bing', 'duckduckgo', 'qwant', 'ecosia', 'yahoo', 'facebook', 'instagram', 'linkedin', 'reddit', 'bsky', 'mastodon', 'youtube'] as $name){
            if(str_contains($host, $name)){
                return $name;
            }
        }
        if(in_array($host, ['t.co', 'x.com', 'twitter.com'])){
            return 'x';
        }
        return null;
    }
}

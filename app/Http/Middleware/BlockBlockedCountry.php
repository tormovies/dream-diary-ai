<?php

namespace App\Http\Middleware;

use App\Models\BlockedCountry;
use App\Services\HasCountryLookup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Гео-контроль стран из таблицы blocked_countries.
 * Режимы: block — 403 «Доступ ограничен»; monitor — только логировать и пропускать.
 * Страна не определена или GeoIP-база отсутствует — пропускаем (fail-open).
 */
class BlockBlockedCountry
{
    /** Пользовательские агенты поисковых систем — не блокируем (SEO-безопасность). */
    private const ALLOWED_AGENTS = [
        'Googlebot',
        'YandexBot',
        'YandexMetrika',
        'Bingbot',
        'Applebot',
        'DuckDuckBot',
        'Baiduspider',
        'Sogou',
    ];

    public function __construct(private HasCountryLookup $geoIp) {}

    public function handle(Request $request, Closure $next): Response
    {
        $map = BlockedCountry::activeMapCached();

        if ($map === []) {
            return $next($request);
        }

        $ua = (string) $request->userAgent();
        foreach (self::ALLOWED_AGENTS as $bot) {
            if ($ua !== '' && str_contains($ua, $bot)) {
                return $next($request);
            }
        }

        $ip = (string) $request->ip();
        $country = $this->geoIp->countryForIp($ip);

        if ($country === null || ! isset($map[$country])) {
            return $next($request);
        }

        $mode = $map[$country];

        BlockedCountry::recordHit(
            $country,
            $mode,
            $ip,
            (string) $request->method(),
            '/'.$request->path(),
            $ua,
            (string) $request->header('referer', ''),
            (string) $request->header('accept-language', ''),
        );

        if ($mode === BlockedCountry::MODE_BLOCK) {
            return response()
                ->view('errors.blocked', ['country' => $country], 403)
                ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
        }

        return $next($request);
    }
}

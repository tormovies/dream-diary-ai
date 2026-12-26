<?php

namespace App\Http\Middleware;

use App\Models\BlockedCountry;
use App\Services\HasCountryLookup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Гео-блокировка стран из таблицы blocked_countries.
 * Выполняется сразу после BlockBlockedIp (prepend в bootstrap/app.php).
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
        $codes = BlockedCountry::activeCodesCached();

        if ($codes === []) {
            return $next($request);
        }

        $ua = (string) $request->userAgent();
        foreach (self::ALLOWED_AGENTS as $bot) {
            if ($ua !== '' && str_contains($ua, $bot)) {
                return $next($request);
            }
        }

        $country = $this->geoIp->countryForIp((string) $request->ip());

        if ($country !== null && in_array($country, $codes, true)) {
            BlockedCountry::recordHit($country, '/'.$request->path());

            return response()
                ->view('errors.blocked', ['country' => $country], 403)
                ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
        }

        return $next($request);
    }
}

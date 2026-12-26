<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class BlockedCountry extends Model
{
    public const MODE_BLOCK = 'block';

    public const MODE_MONITOR = 'monitor';

    public const ACTIVE_MAP_CACHE_KEY = 'blocked_country_active_map_v1';

    /** Не логировать с одного IP чаще раза в N секунд (чтобы лог не взорвался от вала запросов) */
    public const LOG_DEDUPE_SECONDS = 10;

    protected $fillable = [
        'code',
        'mode',
        'note',
        'is_active',
        'hit_count',
        'last_hit_at',
    ];

    protected function casts(): array
    {
        return [
            'mode' => 'string',
            'is_active' => 'boolean',
            'hit_count' => 'integer',
            'last_hit_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::ACTIVE_MAP_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::ACTIVE_MAP_CACHE_KEY));
    }

    /**
     * Карта активных стран: code → mode ('block' | 'monitor'), кэш 5 минут.
     *
     * @return array<string, string>
     */
    public static function activeMapCached(): array
    {
        return array_map(
            'strval',
            Cache::remember(self::ACTIVE_MAP_CACHE_KEY, 300, function () {
                return self::query()
                    ->where('is_active', true)
                    ->pluck('mode', 'code')
                    ->mapWithKeys(fn ($mode, $code) => [
                        mb_strtoupper((string) $code) => mb_strtolower((string) $mode),
                    ])
                    ->all();
            })
        );
    }

    /** Учёт попытки (для block и monitor) + запись в журнал наблюдения для monitor. */
    public static function recordHit(string $code, string $mode, string $ip, string $method, string $path, string $userAgent, string $referer, string $acceptLanguage): void
    {
        $code = mb_strtoupper($code);

        self::query()
            ->where('code', $code)
            ->update([
                'hit_count' => self::raw('hit_count + 1'),
                'last_hit_at' => now(),
            ]);

        if ($mode !== self::MODE_MONITOR) {
            return;
        }

        if (! Cache::has(self::logDedupeKey($code, $ip))) {
            Cache::put(self::logDedupeKey($code, $ip), 1, now()->addSeconds(self::LOG_DEDUPE_SECONDS));

            CountryRequestLog::create([
                'country_code' => $code,
                'ip_address' => mb_substr($ip, 0, 45),
                'method' => mb_substr($method, 0, 10),
                'path' => mb_substr($path, 0, 255),
                'user_agent' => mb_substr($userAgent, 0, 512),
                'referer' => mb_substr($referer, 0, 512),
                'accept_language' => mb_substr($acceptLanguage, 0, 255),
            ]);
        }
    }

    public static function logDedupeKey(string $code, string $ip): string
    {
        return 'country_log_dedupe:'.sha1($code.'|'.$ip);
    }

    public static function normalizeCode(string $input): ?string
    {
        $code = mb_strtoupper(preg_replace('/[^A-Za-z]/', '', trim($input)));

        return strlen($code) === 2 ? $code : null;
    }
}

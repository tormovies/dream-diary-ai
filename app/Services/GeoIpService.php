<?php

namespace App\Services;

use GeoIp2\Database\Reader;
use Illuminate\Support\Facades\Cache;

class GeoIpService implements HasCountryLookup
{
    public const DEFAULT_DB_PATH = 'storage/app/geoip/GeoLite2-Country.mmdb';

    /**
     * Код страны ISO 3166-1 alpha-2 по IP или null (не удалось определить).
     * Результат кэшируется на 30 дней на IP; при недоступной БД — null (fail-open).
     */
    public function countryForIp(string $ip): ?string
    {
        if ($ip === '' || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        $cached = Cache::get($this->cacheKey($ip));
        if ($cached !== null) {
            return $cached === '' ? null : $cached;
        }

        $country = $this->lookup($ip);

        Cache::put($this->cacheKey($ip), $country ?? '', now()->addDays(30));

        return $country;
    }

    /** Путь к mmdb-файлу, переопределяется переменной GEOIP_DB_PATH. */
    public function dbPath(): string
    {
        $path = (string) config('services.geoip.db_path', env('GEOIP_DB_PATH', self::DEFAULT_DB_PATH));

        return base_path($path);
    }

    public function dbExists(): bool
    {
        return is_file($this->dbPath());
    }

    private function lookup(string $ip): ?string
    {
        if (! $this->dbExists()) {
            return null;
        }

        try {
            $reader = new Reader($this->dbPath());
            $record = $reader->country($ip);

            return $record->country->isoCode ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function cacheKey(string $ip): string
    {
        return 'geoip:country:'.sha1($ip);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

class BlockedIp extends Model
{
    /** Кэш карты активных блокировок: cidr → id (по образцу Redirect::ACTIVE_MAP_CACHE_KEY) */
    public const ACTIVE_MAP_CACHE_KEY = 'blocked_ip_active_map_v1';

    /** Сколько секунд кэш считается свежим; суточный счётчик хитов обновляется раз в этот интервал */
    public const HIT_FLUSH_INTERVAL = 60;

    protected $fillable = [
        'cidr',
        'note',
        'expires_at',
        'is_active',
        'hit_count',
        'last_hit_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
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
     * Активные блокировки (учитывается срок): cidr → id.
     *
     * @return array<string, int>
     */
    public static function activeMapCached(): array
    {
        return Cache::remember(self::ACTIVE_MAP_CACHE_KEY, 300, function () {
            return self::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', Date::now()))
                ->pluck('id', 'cidr')
                ->all();
        });
    }

    /**
     * IP попадает под активную блокировку? Возвращает запись-подсеть или null.
     */
    public static function matchFor(string $ip): ?self
    {
        if ($ip === '') {
            return null;
        }

        $long = null;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            if ($long === false) {
                return null;
            }
        }

        foreach (self::activeMapCached() as $cidr => $id) {
            if (self::cidrContains($cidr, $ip, $long)) {
                $record = new self;
                $record->id = $id;
                $record->cidr = $cidr;

                return $record;
            }
        }

        return null;
    }

    /** Учёт попытки: +1 к счётчику записи, запись в журнал, лог-строка. */
    public static function recordHit(self $match, string $path, string $userAgent): void
    {
        BlockedIpHit::create([
            'blocked_ip_id' => $match->id,
            'path' => mb_substr($path, 0, 255),
            'user_agent' => mb_substr($userAgent, 0, 255),
        ]);

        self::query()->whereKey($match->id)->update([
            'hit_count' => self::raw('hit_count + 1'),
            'last_hit_at' => Date::now(),
        ]);

        logger()->info('IP block hit', [
            'cidr' => $match->cidr,
            'path' => $path,
        ]);
    }

    /**
     * Проверить, входит ли IP в CIDR-диапазон (IPv4 и IPv6).
     *
     * @param  string  $cidr  «1.2.3.4» (хост), «10.0.0.0/8», «2001:db8::/32»
     * @param  string|null  $ipv4Long  заранее вычисленный ip2long($ip), если IP — IPv4
     */
    public static function cidrContains(string $cidr, string $ip, ?int $ipv4Long = null): bool
    {
        $parts = explode('/', $cidr);
        $subnet = $parts[0];
        $prefix = isset($parts[1]) ? (int) $parts[1] : null;

        $isV4Cidr = (bool) filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);

        if ($isV4Cidr) {
            if ($ipv4Long === null) {
                return false;
            }
            $netLong = ip2long($subnet);
            if ($netLong === false) {
                return false;
            }
            if ($prefix === null) {
                return $netLong === $ipv4Long;
            }
            if ($prefix < 0 || $prefix > 32) {
                return false;
            }
            if ($prefix === 0) {
                return true;
            }
            $mask = -1 << (32 - $prefix);

            return ($netLong & $mask) === ($ipv4Long & $mask);
        }

        // IPv6
        if (@inet_pton($ip) === false || @inet_pton($subnet) === false) {
            return false;
        }

        $ipBytes = unpack('C*', @inet_pton($ip));
        $netBytes = unpack('C*', @inet_pton($subnet));
        $maxPrefix = strlen(implode('', array_map('chr', $ipBytes))) * 8;
        if ($prefix === null) {
            $prefix = $maxPrefix;
        }
        if ($prefix < 0 || $prefix > $maxPrefix) {
            return false;
        }

        $fullBytes = intdiv($prefix, 8);
        $restBits = $prefix % 8;
        for ($i = 1; $i <= $fullBytes; $i++) {
            if ($ipBytes[$i] !== $netBytes[$i]) {
                return false;
            }
        }
        if ($restBits > 0) {
            $mask = 0xFF << (8 - $restBits);
            if (($ipBytes[$fullBytes + 1] & $mask) !== ($netBytes[$fullBytes + 1] & $mask)) {
                return false;
            }
        }

        return true;
    }

    /** Нормализовать ввод: валидный IP или CIDR → канонический вид, иначе null. */
    public static function normalizeCidr(string $input): ?string
    {
        $input = trim($input);
        $parts = explode('/', $input);
        $ip = $parts[0];
        $prefix = $parts[1] ?? null;

        $isV4 = (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
        $isV6 = (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
        if (! $isV4 && ! $isV6) {
            return null;
        }

        if ($prefix === null) {
            return $isV4 ? $ip : inet_ntop(@inet_pton($ip));
        }

        if (! ctype_digit($prefix)) {
            return null;
        }
        $prefix = (int) $prefix;
        $max = $isV4 ? 32 : 128;
        if ($prefix < 0 || $prefix > $max) {
            return null;
        }

        $canonical = $isV4 ? $ip : inet_ntop(@inet_pton($ip));

        return $canonical.'/'.$prefix;
    }
}

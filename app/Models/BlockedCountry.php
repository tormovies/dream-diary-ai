<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class BlockedCountry extends Model
{
    public const ACTIVE_LIST_CACHE_KEY = 'blocked_country_active_list_v1';

    protected $fillable = [
        'code',
        'note',
        'is_active',
        'hit_count',
        'last_hit_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'hit_count' => 'integer',
            'last_hit_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::ACTIVE_LIST_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::ACTIVE_LIST_CACHE_KEY));
    }

    /**
     * Активные коды стран (учитывая срок действия кэша 5 минут).
     *
     * @return list<string>
     */
    public static function activeCodesCached(): array
    {
        return array_map(
            'strval',
            array_values(Cache::remember(self::ACTIVE_LIST_CACHE_KEY, 300, function () {
                return self::query()
                    ->where('is_active', true)
                    ->pluck('code')
                    ->map(fn ($code) => mb_strtoupper((string) $code))
                    ->all();
            }))
        );
    }

    /** Учёт попытки из заблокированной страны. */
    public static function recordHit(string $code, string $path): void
    {
        self::query()
            ->where('code', mb_strtoupper($code))
            ->update([
                'hit_count' => self::raw('hit_count + 1'),
                'last_hit_at' => now(),
            ]);

        logger()->info('Country block hit', [
            'country' => mb_strtoupper($code),
            'path' => $path,
        ]);
    }

    public static function normalizeCode(string $input): ?string
    {
        $code = mb_strtoupper(preg_replace('/[^A-Za-z]/', '', trim($input)));

        return strlen($code) === 2 ? $code : null;
    }
}

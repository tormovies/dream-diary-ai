<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class YandexMetrikaImportService
{
    private const PAGE_LIMIT = 10000;

    private const QUERY_LIMIT = 10000;

    public function __construct(private YandexMetrikaService $api) {}

    public function tick(): void
    {
        $lock = Cache::lock('yandex-metrika-import', 900);
        if (! $lock->get()) {
            return;
        }
        try {
            $counter = $this->api->counterId();
            if ($counter === '') {
                return;
            }
            $errors = [];
            foreach (['syncPages' => 'страницы', 'syncQueries' => 'запросы', 'syncQueryPages' => 'связки запрос-страница'] as $method => $label) {
                try {
                    $this->{$method}($counter);
                } catch (\Throwable $e) {
                    $errors[] = $label.': '.$e->getMessage();
                    Setting::setValue('yandex_metrika_last_'.$label.'_error', $e->getMessage());
                }
            }
            if ($errors !== []) {
                throw new RuntimeException(implode(' | ', $errors));
            }
            Setting::setValue('yandex_metrika_last_error', null);
            Setting::setValue('yandex_metrika_last_tick', now()->toIso8601String());
        } catch (\Throwable $e) {
            Setting::setValue('yandex_metrika_last_error', $e->getMessage());
            if (! str_contains($e->getMessage(), ': ')) {
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    public function syncPages(string $counter): void
    {
        [$from, $to] = $this->period();
        $localHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $offset = 0;
        do {
            $data = $this->api->request('', [
                'date1' => $from, 'date2' => $to,
                'dimensions' => 'ym:pv:date,ym:pv:URL',
                'metrics' => 'ym:pv:users',
                'sort' => 'ym:pv:date',
                'limit' => self::PAGE_LIMIT, 'offset' => $offset + 1,
            ]);
            $rows = $data['data'] ?? [];
            foreach ($rows as $row) {
                $dimensions = $row['dimensions'] ?? [];
                $date = $dimensions[0]['name'] ?? null;
                $url = $dimensions[1]['name'] ?? null;
                $metrics = $row['metrics'] ?? [];
                if (! is_string($date) || ! is_string($url)) {
                    continue;
                }
                $parts = parse_url($url);
                if (! is_array($parts) || strtolower((string) ($parts['host'] ?? '')) !== $localHost) {
                    continue;
                }
                $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
                $this->upsertPageStat($counter, $date, $path, [
                    $metrics[0] ?? 0,
                    $metrics[0] ?? 0,
                    $metrics[0] ?? 0,
                    null,
                    null,
                ]);
            }
            $offset += count($rows);
        } while (count($rows) === self::PAGE_LIMIT && isset($data['total_rows']) && $offset < (int) $data['total_rows'] && $offset < 200000);
    }

    public function syncQueries(string $counter): void
    {
        [$from, $to] = $this->period();
        $offset = 0;
        do {
            $data = $this->api->request('', [
                'date1' => $from, 'date2' => $to,
                'dimensions' => 'ym:s:date,ym:s:searchPhrase',
                'metrics' => 'ym:s:visits,ym:s:users',
                'sort' => 'ym:s:date',
                'limit' => self::QUERY_LIMIT, 'offset' => $offset + 1,
            ]);
            $rows = $data['data'] ?? [];
            foreach ($rows as $row) {
                $dimensions = $row['dimensions'] ?? [];
                $date = $dimensions[0]['name'] ?? null;
                $phrase = $dimensions[1]['name'] ?? null;
                if (! is_string($date) || ! is_string($phrase)) {
                    continue;
                }
                $this->upsertQueryStat($counter, $date, $phrase, $row['metrics'] ?? []);
            }
            $offset += count($rows);
        } while (count($rows) === self::QUERY_LIMIT && isset($data['total_rows']) && $offset < (int) $data['total_rows'] && $offset < 200000);
        $this->markSyncedThrough($to);
    }

    public function syncQueryPages(string $counter): void
    {
        [$from, $to] = $this->period('yandex_metrika_query_pages_synced_date');
        $localHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $offset = 0;
        do {
            $data = $this->api->request('', [
                'date1' => $from, 'date2' => $to,
                'dimensions' => 'ym:s:date,ym:s:searchPhrase,ym:s:endURL',
                'metrics' => 'ym:s:visits,ym:s:users',
                'sort' => 'ym:s:date',
                'limit' => self::QUERY_LIMIT, 'offset' => $offset + 1,
            ]);
            $rows = $data['data'] ?? [];
            foreach ($rows as $row) {
                $dimensions = $row['dimensions'] ?? [];
                $date = $dimensions[0]['name'] ?? null;
                $phrase = $dimensions[1]['name'] ?? null;
                $url = $dimensions[2]['name'] ?? null;
                if (! is_string($date) || ! is_string($phrase) || ! is_string($url)) {
                    continue;
                }
                if (trim($phrase) === '') {
                    continue;
                }
                $parts = parse_url($url);
                if (! is_array($parts) || strtolower((string) ($parts['host'] ?? '')) !== $localHost) {
                    continue;
                }
                $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
                $this->upsertQueryPageStat($counter, $date, $phrase, $path, $row['metrics'] ?? []);
            }
            $offset += count($rows);
        } while (count($rows) === self::QUERY_LIMIT && isset($data['total_rows']) && $offset < (int) $data['total_rows'] && $offset < 200000);
        $this->markSyncedThrough($to, 'yandex_metrika_query_pages_synced_date');
    }

    private function upsertPageStat(string $counter, string $date, string $path, array $metrics): void
    {
        $values = $this->numeric($metrics);
        DB::table('metrika_page_stats')->upsert([
            [
                'counter_id' => $counter, 'date' => $date, 'path_hash' => hash('sha256', $path), 'path' => $path,
                'visits' => $values[0], 'users' => $values[1], 'pageviews' => $values[2],
                'bounce_rate' => $values[3], 'avg_visit_duration_seconds' => $values[4],
                'created_at' => now(), 'updated_at' => now(),
            ],
        ], ['counter_id', 'date', 'path_hash'], ['visits', 'users', 'pageviews', 'bounce_rate', 'avg_visit_duration_seconds', 'updated_at']);
    }

    private function upsertQueryStat(string $counter, string $date, string $phrase, array $metrics): void
    {
        $values = $this->numeric($metrics);
        DB::table('metrika_query_stats')->upsert([
            [
                'counter_id' => $counter, 'date' => $date, 'query_hash' => hash('sha256', $phrase), 'query' => $phrase,
                'visits' => $values[0], 'users' => $values[1],
                'created_at' => now(), 'updated_at' => now(),
            ],
        ], ['counter_id', 'date', 'query_hash'], ['visits', 'users', 'updated_at']);
    }

    private function upsertQueryPageStat(string $counter, string $date, string $phrase, string $path, array $metrics): void
    {
        $values = $this->numeric($metrics);
        DB::table('metrika_query_page_stats')->upsert([
            [
                'counter_id' => $counter, 'date' => $date, 'query_hash' => hash('sha256', $phrase), 'query' => $phrase,
                'path_hash' => hash('sha256', $path), 'path' => $path,
                'visits' => $values[0], 'users' => $values[1],
                'created_at' => now(), 'updated_at' => now(),
            ],
        ], ['counter_id', 'date', 'query_hash', 'path_hash'], ['visits', 'users', 'updated_at']);
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: ?float, 4: ?float}
     */
    private function numeric(array $metrics): array
    {
        $get = fn ($index) => array_key_exists($index, $metrics) && is_numeric($metrics[$index]) ? 0 + $metrics[$index] : 0;
        $nullable = fn ($index) => array_key_exists($index, $metrics) && $metrics[$index] !== null && is_numeric($metrics[$index]) ? round((float) $metrics[$index], 2) : null;

        return [
            (int) floor($get(0)), (int) floor($get(1)), (int) floor($get(2)),
            $nullable(3), $nullable(4),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function period(string $watermarkKey = 'yandex_metrika_last_synced_date'): array
    {
        $last = Setting::getValue($watermarkKey);
        $from = is_string($last) && Carbon::hasFormat($last, 'Y-m-d') && Carbon::parse($last)->gt(now('Europe/Moscow')->subDays(31))
            ? $last
            : now('Europe/Moscow')->subDays(30)->toDateString();

        return [$from, now('Europe/Moscow')->subDay()->toDateString()];
    }

    public function markSyncedThrough(string $date, string $watermarkKey = 'yandex_metrika_last_synced_date'): void
    {
        Setting::setValue($watermarkKey, $date);
    }
}

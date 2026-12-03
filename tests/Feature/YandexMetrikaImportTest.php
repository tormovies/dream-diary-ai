<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\YandexMetrikaImportService;
use App\Services\YandexMetrikaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YandexMetrikaImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_metrika_block_and_empty_tables(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin', 'nickname' => 'seo-admin']));
        Setting::setValue('yandex_metrika_id', '89409547');
        foreach (['pages', 'queries', 'loading'] as $tab) {
            $this->get(route('admin.seo.yandex.index', ['tab' => $tab]))->assertOk()->assertSee('SEO / Яндекс');
        }
        $this->get(route('admin.seo.yandex.index', ['tab' => 'loading']))->assertOk()->assertSee('89409547');
    }

    public function test_tick_imports_page_and_query_stats(): void
    {
        config(['app.url' => 'https://example.test']);
        Setting::setValue('yandex_metrika_id', '89409547');
        Setting::setValue('yandex_seo_token', \Illuminate\Support\Facades\Crypt::encryptString('shared-secret'));
        $date = now('Europe/Moscow')->subDay()->toDateString();
        Http::fake([
            'api-metrika.yandex.net/stat/v1/data*' => Http::sequence()
                ->push(['total_rows' => 1, 'data' => [[
                    'dimensions' => [['name' => $date], ['name' => 'https://example.test/tolkovanie-snov/abc']],
                    'metrics' => [12, 9, 31, 25.5, 95.4],
                ]]])
                ->push(['total_rows' => 1, 'data' => [[
                    'dimensions' => [['name' => $date], ['name' => 'сон про воду']],
                    'metrics' => [7, 5],
                ]]])
                ->push(['total_rows' => 0, 'data' => []])
                ->push(['total_rows' => 0, 'data' => []]),
        ]);
        app(YandexMetrikaImportService::class)->tick();

        $this->assertDatabaseHas('metrika_page_stats', [
            'counter_id' => '89409547', 'date' => $date, 'path' => '/tolkovanie-snov/abc',
            'visits' => 12, 'users' => 12, 'pageviews' => 12,
        ]);
        $page = \Illuminate\Support\Facades\DB::table('metrika_page_stats')->first();
        $this->assertSame(12, (int) $page->visits);
        $this->assertSame(12, (int) $page->pageviews);
        $this->assertNull($page->bounce_rate);
        $this->assertDatabaseHas('metrika_query_stats', [
            'counter_id' => '89409547', 'date' => $date, 'query' => 'сон про воду', 'visits' => 7, 'users' => 5,
        ]);
        $this->assertNull(Setting::getValue('yandex_metrika_last_error'));
        $this->assertSame($date, Setting::getValue('yandex_metrika_last_synced_date'));
    }

    public function test_queries_tab_merges_metrika_rows_with_webmaster_columns(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin', 'nickname' => 'seo-admin']));
        Setting::setValue('yandex_metrika_id', '89409547');
        $date = now('Europe/Moscow')->subDay()->toDateString();
        \Illuminate\Support\Facades\DB::table('metrika_query_stats')->insert([
            'counter_id' => '89409547', 'date' => $date, 'query_hash' => hash('sha256', 'сон про воду'),
            'query' => 'сон про воду', 'visits' => 7, 'users' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $response = $this->get(route('admin.seo.yandex.index', ['tab' => 'queries']))->assertOk();
        $response->assertSee('сон про воду', false)->assertSee('Метрика', false);
    }

    public function test_queries_tab_shows_metrika_only_row_with_zero_webmaster_columns(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin', 'nickname' => 'seo-admin']));
        Setting::setValue('yandex_metrika_id', '89409547');
        $date = now('Europe/Moscow')->subDay()->toDateString();
        \Illuminate\Support\Facades\DB::table('metrika_query_stats')->insert([
            ['counter_id' => '89409547', 'date' => $date, 'query_hash' => hash('sha256', 'сон про воду'),
                'query' => 'сон про воду', 'visits' => 7, 'users' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['counter_id' => '89409547', 'date' => now('Europe/Moscow')->subDays(2)->toDateString(), 'query_hash' => hash('sha256', 'сон про воду'),
                'query' => 'сон про воду', 'visits' => 3, 'users' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $response = $this->get(route('admin.seo.yandex.index', ['tab' => 'queries']))->assertOk();
        $rows = $response->viewData('rows');
        $this->assertSame(1, $rows->count());
        $row = $rows->first();
        $this->assertSame(10, (int) $row->metrika_visits);
        $this->assertSame(7, (int) $row->metrika_users);
        $this->assertSame(0, (int) $row->clicks);
        $this->assertSame(0, (int) $row->impressions);
        $this->assertEqualsWithDelta(0.0, (float) $row->ctr, 0.001);
    }

    public function test_tabs_sort_by_metrika_visits_and_users(): void
    {
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin', 'nickname' => 'seo-admin']));
        config(['app.url' => 'https://example.test']);
        Setting::setValue('yandex_metrika_id', '89409547');
        Setting::setValue('yandex_seo_host_id', 'ru:12345:https://example.test');
        $now = now();
        foreach ([
            ['/popular', hash('sha256', '/popular'), 20, 15],
            ['/quiet', hash('sha256', '/quiet'), 4, 3],
        ] as [$path, $pathHash, $visits, $users]) {
            \Illuminate\Support\Facades\DB::table('yandex_seo_pages')->insert([
                'host_id' => 'ru:12345:https://example.test', 'url_hash' => $pathHash, 'url' => 'https://example.test'.$path,
                'path' => $path, 'created_at' => $now, 'updated_at' => $now,
            ]);
            \Illuminate\Support\Facades\DB::table('metrika_page_stats')->insert([
                'counter_id' => '89409547', 'date' => now('Europe/Moscow')->subDay()->toDateString(), 'path_hash' => $pathHash,
                'path' => $path, 'visits' => $visits, 'users' => $users, 'pageviews' => $visits,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        \Illuminate\Support\Facades\DB::table('metrika_query_stats')->insert([
            ['counter_id' => '89409547', 'date' => now('Europe/Moscow')->subDay()->toDateString(), 'query_hash' => hash('sha256', 'сон про воду'),
                'query' => 'сон про воду', 'visits' => 20, 'users' => 15, 'created_at' => $now, 'updated_at' => $now],
            ['counter_id' => '89409547', 'date' => now('Europe/Moscow')->subDay()->toDateString(), 'query_hash' => hash('sha256', 'сон про дождь'),
                'query' => 'сон про дождь', 'visits' => 4, 'users' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $pages = $this->get(route('admin.seo.yandex.index', ['tab' => 'pages', 'sort' => 'metrika_visits']))->assertOk()->viewData('rows');
        $this->assertSame('/popular', $pages->first()->path);
        $pages = $this->get(route('admin.seo.yandex.index', ['tab' => 'pages', 'sort' => 'metrika_users', 'direction' => 'asc']))->assertOk()->viewData('rows');
        $this->assertSame('/quiet', $pages->first()->path);
        $queries = $this->get(route('admin.seo.yandex.index', ['tab' => 'queries', 'sort' => 'metrika_visits']))->assertOk()->viewData('rows');
        $this->assertSame('сон про воду', $queries->first()->query);
    }

    public function test_api_error_is_recorded_in_settings(): void
    {
        config(['app.url' => 'https://example.test']);
        Setting::setValue('yandex_metrika_id', '89409547');
        Setting::setValue('yandex_seo_token', \Illuminate\Support\Facades\Crypt::encryptString('shared-secret'));
        Http::fake([
            'api-metrika.yandex.net/*' => Http::response(['message' => 'Доступ не предоставлен'], 403),
        ]);
        app(YandexMetrikaImportService::class)->tick();
        $error = (string) Setting::getValue('yandex_metrika_last_error');
        $this->assertStringContainsString('403', $error);
        $this->assertStringContainsString('страницы', $error);
        $this->assertStringContainsString('запросы', $error);
        $this->assertStringContainsString('Доступ не предоставлен', $error);
        $this->assertNull(Setting::getValue('yandex_metrika_last_tick'));
    }

    public function test_token_falls_back_to_shared_webmaster_token(): void
    {
        Setting::setValue('yandex_seo_token', \Illuminate\Support\Facades\Crypt::encryptString('shared-secret'));
        $service = app(YandexMetrikaService::class);
        $this->assertSame('shared-secret', $service->token());
        Setting::setValue('yandex_metrika_token', \Illuminate\Support\Facades\Crypt::encryptString('dedicated-secret'));
        $this->assertSame('dedicated-secret', $service->token());
    }
}

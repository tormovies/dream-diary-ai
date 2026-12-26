<?php

namespace Tests\Feature;

use App\Models\BlockedCountry;
use App\Models\CountryRequestLog;
use App\Services\HasCountryLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BlockedCountryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->singleton(HasCountryLookup::class, function () {
            return new class implements HasCountryLookup
            {
                public function countryForIp(string $ip): ?string
                {
                    return str_starts_with($ip, '103.') ? 'SG' : 'RU';
                }

                public function dbPath(): string
                {
                    return 'test';
                }

                public function dbExists(): bool
                {
                    return true;
                }
            };
        });
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }

    public function test_blocked_country_gets_403(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block', 'note' => 'паразитный трафик']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])
            ->assertStatus(403)
            ->assertSee('Доступ с вашего адреса ограничен')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_monitored_country_passes_but_logs_request(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'monitor']);
        Cache::flush();

        $this->get('/symbol', [
            'REMOTE_ADDR' => '103.10.55.99',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 TestBot',
            'HTTP_REFERER' => 'https://example.org/',
            'HTTP_ACCEPT_LANGUAGE' => 'en-SG,en;q=0.9',
        ])->assertOk();

        $log = CountryRequestLog::query()->sole();
        $this->assertSame('SG', $log->country_code);
        $this->assertSame('103.10.55.99', $log->ip_address);
        $this->assertSame('GET', $log->method);
        $this->assertSame('/symbol', $log->path);
        $this->assertSame('Mozilla/5.0 TestBot', $log->user_agent);
        $this->assertSame('https://example.org/', $log->referer);
        $this->assertSame('en-SG,en;q=0.9', $log->accept_language);
    }

    public function test_monitor_log_is_deduped_per_ip(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'monitor']);
        Cache::flush();

        for ($i = 0; $i < 5; $i++) {
            $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertOk();
        }

        $this->assertSame(1, CountryRequestLog::query()->count());
    }

    public function test_hit_counter_grows_in_both_modes(): void
    {
        $country = BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertStatus(403);
        $this->assertSame(1, $country->fresh()->hit_count);

        $country->update(['mode' => 'monitor']);
        Cache::flush();

        $this->get('/', ['REMOTE_ADDR' => '103.10.1.2'])->assertOk();
        $this->assertSame(2, $country->fresh()->hit_count);
    }

    public function test_other_countries_pass_without_log(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block']);

        $this->get('/', ['REMOTE_ADDR' => '5.144.100.20'])->assertOk();
        $this->assertSame(0, CountryRequestLog::query()->count());
    }

    public function test_disabled_country_passes(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block', 'is_active' => false]);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertOk();
    }

    public function test_blocked_page_has_no_metrika(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block']);

        $response = $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertStatus(403);

        $this->assertStringNotContainsString('mc.yandex.ru', $response->getContent());
        $this->assertStringNotContainsString('ym(', $response->getContent());
    }

    public function test_no_countries_means_no_geoip_calls(): void
    {
        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertOk();
        $this->assertSame(0, CountryRequestLog::query()->count());
    }

    public function test_search_bot_agent_bypasses_geo_controls(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)'])
            ->assertOk();
        $this->assertSame(0, CountryRequestLog::query()->count());
    }

    public function test_regular_agent_from_blocked_country_is_blocked(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'block']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0'])
            ->assertStatus(403);
    }

    public function test_monitor_page_shows_aggregates(): void
    {
        $admin = \App\Models\User::factory()->create([
            'nickname' => 'ipadmin',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
        BlockedCountry::query()->create(['code' => 'SG', 'mode' => 'monitor']);
        Cache::flush();

        $this->get('/symbol', [
            'REMOTE_ADDR' => '103.10.55.99',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 TestBot',
        ])->assertOk();

        $this->actingAs($admin)->get(route('admin.blocked-ips.monitor'))
            ->assertOk()
            ->assertSee('/symbol')
            ->assertSee('103.10.55.99')
            ->assertSee('Mozilla/5.0 TestBot');
    }
}

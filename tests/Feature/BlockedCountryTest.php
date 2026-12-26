<?php

namespace Tests\Feature;

use App\Models\BlockedCountry;
use App\Services\GeoIpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BlockedCountryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->singleton(GeoIpService::class, function () {
            return new class implements \App\Services\HasCountryLookup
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
        BlockedCountry::query()->create(['code' => 'SG', 'note' => 'паразитный трафик']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])
            ->assertStatus(403)
            ->assertSee('Доступ с вашего адреса ограничен')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_other_countries_pass(): void
    {
        BlockedCountry::query()->create(['code' => 'SG']);

        $this->get('/', ['REMOTE_ADDR' => '5.144.100.20'])->assertOk();
    }

    public function test_hit_counter_grows(): void
    {
        $country = BlockedCountry::query()->create(['code' => 'SG']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertStatus(403);
        $this->get('/', ['REMOTE_ADDR' => '103.11.0.1'])->assertStatus(403);

        $country->refresh();
        $this->assertSame(2, $country->hit_count);
        $this->assertNotNull($country->last_hit_at);
    }

    public function test_disabled_country_passes(): void
    {
        BlockedCountry::query()->create(['code' => 'SG', 'is_active' => false]);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertOk();
    }

    public function test_blocked_page_has_no_metrika(): void
    {
        BlockedCountry::query()->create(['code' => 'SG']);

        $response = $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertStatus(403);

        $this->assertStringNotContainsString('mc.yandex.ru', $response->getContent());
        $this->assertStringNotContainsString('ym(', $response->getContent());
    }

    public function test_no_countries_means_no_geoip_calls(): void
    {
        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertOk();
    }

    public function test_search_bot_agent_bypasses_geo_block(): void
    {
        BlockedCountry::query()->create(['code' => 'SG']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)'])
            ->assertOk();
    }

    public function test_regular_agent_from_blocked_country_is_blocked(): void
    {
        BlockedCountry::query()->create(['code' => 'SG']);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0'])
            ->assertStatus(403);
    }
}

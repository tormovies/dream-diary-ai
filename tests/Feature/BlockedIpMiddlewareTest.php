<?php

namespace Tests\Feature;

use App\Models\BlockedIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BlockedIpMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocked_ip_gets_403_message_page(): void
    {
        BlockedIp::query()->create(['cidr' => '203.0.113.7', 'note' => 'тест', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.7'])
            ->assertStatus(403)
            ->assertSee('Доступ с вашего адреса ограничен')
            ->assertSee('просим прекратить', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_other_ips_are_not_affected(): void
    {
        BlockedIp::query()->create(['cidr' => '203.0.113.7', 'note' => 'тест', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '198.51.100.5'])->assertOk();
    }

    public function test_cidr_subnet_blocks_range(): void
    {
        BlockedIp::query()->create(['cidr' => '103.10.0.0/16', 'note' => 'сингапурские прокси', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '103.10.55.99'])->assertStatus(403);
        $this->get('/', ['REMOTE_ADDR' => '103.11.0.1'])->assertOk();
    }

    public function test_hit_is_recorded(): void
    {
        $blocked = BlockedIp::query()->create(['cidr' => '203.0.113.7', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.7'])->assertStatus(403);

        $this->assertDatabaseHas('blocked_ip_hits', ['blocked_ip_id' => $blocked->id]);
        $blocked->refresh();
        $this->assertSame(1, $blocked->hit_count);
        $this->assertNotNull($blocked->last_hit_at);
    }

    public function test_expired_block_is_ignored(): void
    {
        BlockedIp::query()->create([
            'cidr' => '203.0.113.7',
            'is_active' => true,
            'expires_at' => now()->subHour(),
        ]);

        BlockedIp::activeMapCached();
        Cache::forget(BlockedIp::ACTIVE_MAP_CACHE_KEY);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.7'])->assertOk();
    }

    public function test_inactive_block_is_ignored(): void
    {
        BlockedIp::query()->create(['cidr' => '203.0.113.7', 'is_active' => false]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.7'])->assertOk();
    }

    public function test_unblock_takes_effect_immediately(): void
    {
        $blocked = BlockedIp::query()->create(['cidr' => '203.0.113.7', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.7'])->assertStatus(403);

        $blocked->delete();

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.7'])->assertOk();
    }

    public function test_ipv6_block(): void
    {
        BlockedIp::query()->create(['cidr' => '2001:db8::/32', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '2001:db8:dead::1'])->assertStatus(403);
        $this->get('/', ['REMOTE_ADDR' => '2001:db9::1'])->assertOk();
    }

    public function test_block_wins_over_gone_url(): void
    {
        BlockedIp::query()->create(['cidr' => '203.0.113.7', 'is_active' => true]);

        $this->get('/kakaya-to-udalennaya-stranica', ['REMOTE_ADDR' => '203.0.113.7'])
            ->assertStatus(403)
            ->assertSee('Доступ с вашего адреса ограничен');
    }
}

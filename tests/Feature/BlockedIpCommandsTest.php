<?php

namespace Tests\Feature;

use App\Models\BlockedIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BlockedIpCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_block_command_creates_block(): void
    {
        Artisan::call('ip:block', [
            'ip' => '203.0.113.9',
            '--note' => 'нагрузка с прокси',
        ]);

        $this->assertDatabaseHas('blocked_ips', [
            'cidr' => '203.0.113.9',
            'note' => 'нагрузка с прокси',
            'is_active' => true,
        ]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.9'])->assertStatus(403);
    }

    public function test_block_command_supports_cidr_and_expiry(): void
    {
        Artisan::call('ip:block', [
            'ip' => '103.10.0.0/16',
            '--hours' => '48',
        ]);

        $row = \App\Models\BlockedIp::query()->where('cidr', '103.10.0.0/16')->first();

        $this->assertNotNull($row);
        $this->assertTrue($row->expires_at->gt(now()->addHours(47)));
    }

    public function test_block_command_rejects_invalid_input(): void
    {
        Artisan::call('ip:block', ['ip' => 'not-an-ip']);

        $this->assertDatabaseCount('blocked_ips', 0);
    }

    public function test_unblock_command_removes_block(): void
    {
        BlockedIp::query()->create(['cidr' => '203.0.113.9', 'is_active' => true]);

        Artisan::call('ip:unblock', ['ip' => '203.0.113.9']);

        $this->assertDatabaseCount('blocked_ips', 0);
        $this->get('/', ['REMOTE_ADDR' => '203.0.113.9'])->assertOk();
    }

    public function test_list_command_shows_blocks(): void
    {
        BlockedIp::query()->create([
            'cidr' => '103.10.0.0/16',
            'note' => 'сингапурские прокси',
            'hit_count' => 5,
        ]);

        $output = Artisan::output();
        Artisan::call('ip:list');
        $output = Artisan::output();

        $this->assertStringContainsString('103.10.0.0/16', $output);
        $this->assertStringContainsString('сингапурские прокси', $output);
    }
}

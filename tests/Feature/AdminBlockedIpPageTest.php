<?php

namespace Tests\Feature;

use App\Models\BlockedIp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBlockedIpPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'nickname' => 'ipadmin',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
    }

    public function test_admin_page_lists_blocks_and_recent_hits(): void
    {
        BlockedIp::query()->create(['cidr' => '103.10.0.0/16', 'note' => 'сингапурские прокси', 'hit_count' => 7]);

        $response = $this->actingAs($this->admin())->get(route('admin.blocked-ips.index'));

        $response->assertOk()
            ->assertSee('Блокировка IP-адресов')
            ->assertSee('103.10.0.0/16')
            ->assertSee('сингапурские прокси')
            ->assertSee('Заблокированные пока не пытались зайти');
    }

    public function test_non_admin_cannot_access_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.blocked-ips.index'))
            ->assertForbidden();
    }

    public function test_admin_can_create_block_via_form(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.blocked-ips.store'), [
            'cidr' => '203.0.113.66',
            'note' => 'парсер',
        ]);

        $response->assertRedirect(route('admin.blocked-ips.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('blocked_ips', ['cidr' => '203.0.113.66', 'note' => 'парсер', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.66'])->assertStatus(403);
    }

    public function test_create_validates_cidr_and_hours(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.blocked-ips.store'), ['cidr' => 'not-an-ip'])
            ->assertSessionHasErrors('cidr');
        $this->assertDatabaseCount('blocked_ips', 0);

        $this->actingAs($admin)->post(route('admin.blocked-ips.store'), ['cidr' => '1.2.3.4', 'hours' => 0])
            ->assertSessionHasErrors('hours');
        $this->assertDatabaseCount('blocked_ips', 0);
    }

    public function test_admin_can_update_existing_block_via_form(): void
    {
        BlockedIp::query()->create(['cidr' => '203.0.113.66', 'note' => 'старый', 'is_active' => true]);

        $this->actingAs($this->admin())->post(route('admin.blocked-ips.store'), [
            'cidr' => '203.0.113.66',
            'note' => 'новый комментарий',
            'hours' => 24,
        ])->assertRedirect(route('admin.blocked-ips.index'));

        $row = BlockedIp::query()->where('cidr', '203.0.113.66')->first();
        $this->assertSame('новый комментарий', $row->note);
        $this->assertTrue($row->expires_at->gt(now()->addHours(23)));
    }

    public function test_admin_can_toggle_and_delete_block(): void
    {
        $admin = $this->admin();
        $blocked = BlockedIp::query()->create(['cidr' => '203.0.113.66', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.blocked-ips.toggle', $blocked))
            ->assertRedirect(route('admin.blocked-ips.index'));
        $this->assertFalse($blocked->fresh()->is_active);
        $this->get('/', ['REMOTE_ADDR' => '203.0.113.66'])->assertOk();

        $this->actingAs($admin)->post(route('admin.blocked-ips.toggle', $blocked))
            ->assertRedirect(route('admin.blocked-ips.index'));
        $this->assertTrue($blocked->fresh()->is_active);

        $this->actingAs($admin)->delete(route('admin.blocked-ips.destroy', $blocked))
            ->assertRedirect(route('admin.blocked-ips.index'));
        $this->assertDatabaseCount('blocked_ips', 0);
        $this->get('/', ['REMOTE_ADDR' => '203.0.113.66'])->assertOk();
    }

    public function test_recent_hits_are_shown_on_page(): void
    {
        $blocked = BlockedIp::query()->create(['cidr' => '203.0.113.66', 'is_active' => true]);

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.66'])->assertStatus(403);

        $this->actingAs($this->admin())->get(route('admin.blocked-ips.index'))
            ->assertOk()
            ->assertSee('203.0.113.66')
            ->assertSee('Последние заблокированные попытки');
    }
}

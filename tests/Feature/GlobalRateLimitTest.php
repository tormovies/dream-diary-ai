<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class GlobalRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear(md5('global-ip'.'gw:'.sha1('203.0.113.50')));
    }

    public function test_normal_browsing_is_not_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->get('/', ['REMOTE_ADDR' => '203.0.113.50'])->assertOk();
        }
    }

    public function test_flooded_ip_gets_429_page(): void
    {
        for ($i = 0; $i < 240; $i++) {
            RateLimiter::hit(md5('global-ip'.'gw:'.sha1('203.0.113.50')), 60);
        }

        $this->get('/', ['REMOTE_ADDR' => '203.0.113.50'])
            ->assertStatus(429)
            ->assertSee('Слишком много запросов')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}

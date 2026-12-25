<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class DreamAnalyzerThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        RateLimiter::clear(md5('dream-analyzer'.'da:203.0.113.77'));

        parent::tearDown();
    }

    public function test_analyzer_post_is_throttled_after_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit(md5('dream-analyzer'.'da:203.0.113.77'), 3600);
        }

        $this->post('/tolkovanie-snov', ['dream_description' => 'Мне приснился длинный сон про воду'], ['REMOTE_ADDR' => '203.0.113.77'])
            ->assertStatus(429)
            ->assertSee('Слишком много запросов');
    }

    public function test_analyzer_get_page_is_not_hour_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit(md5('dream-analyzer'.'da:203.0.113.77'), 3600);
        }

        $this->get('/tolkovanie-snov', ['REMOTE_ADDR' => '203.0.113.77'])->assertOk();
    }
}

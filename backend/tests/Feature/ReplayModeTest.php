<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplayModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(EngineSource::class, new ReplayEngineSource(resource_path('demo/demo_session.json')));
    }

    private function owner(): User
    {
        return User::create(['name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-battery', 'role' => 'owner']);
    }

    public function test_dashboard_serves_recorded_session(): void
    {
        $this->actingAs($this->owner())->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJson(['engine_online' => true, 'mode' => 'paper'])
            ->assertJsonPath('model_confidence.threshold', 0.97);
    }

    public function test_trades_and_performance_come_from_recording(): void
    {
        $this->actingAs($this->owner());
        $page = $this->getJson('/api/v1/trades?per_page=2')->assertOk();
        $this->assertCount(2, $page->json('data'));
        $this->assertGreaterThan(2, $page->json('total'));
        $first = $page->json('data.0.id');
        $this->getJson("/api/v1/trades/{$first}")->assertOk()->assertJsonPath('id', $first);

        // All recorded trades are labelled tests, so strategy statistics are empty.
        $this->getJson('/api/v1/performance')->assertOk()->assertJson(['total_trades' => 0]);
        $this->getJson('/api/v1/performance?include_test=1')->assertOk()
            ->assertJson(['total_trades' => $page->json('total')]);
    }

    public function test_market_history_returns_recent_samples(): void
    {
        $samples = $this->actingAs($this->owner())->getJson('/api/v1/market/history?seconds=60')
            ->assertOk()->json('samples');
        $this->assertCount(60, $samples);
        $this->assertGreaterThan(0, $samples[0]['price']);
        $this->assertLessThan($samples[59]['t_ms'], $samples[0]['t_ms']);
    }

    public function test_holding_time_study_is_served_to_any_signed_in_user(): void
    {
        $this->getJson('/api/v1/studies/holding-time')->assertUnauthorized();
        $viewer = User::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-battery', 'role' => 'viewer']);
        $res = $this->actingAs($viewer)->getJson('/api/v1/studies/holding-time')->assertOk();
        $this->assertCount(6, $res->json('results'));
        $this->assertSame(array_sum(array_column($res->json('results'), 'trades')), count($res->json('trades')));
    }

    public function test_ai_model_results_are_served(): void
    {
        $this->getJson('/api/v1/studies/ai-model')->assertUnauthorized();
        $res = $this->actingAs($this->owner())->getJson('/api/v1/studies/ai-model')->assertOk();
        $this->assertCount(3, $res->json('v1.horizons'));
        $this->assertCount(3, $res->json('v2.horizons'));
        $this->assertNotEmpty($res->json('v2.horizons.0.confidence_vs_reality'));
    }

    public function test_bot_commands_are_refused(): void
    {
        $this->actingAs($this->owner())->postJson('/api/v1/bot/start')->assertStatus(409);
    }

    public function test_page_shows_replay_banner(): void
    {
        $this->get('/')->assertOk()->assertSee('replaying a paper-trading session recorded');
    }
}

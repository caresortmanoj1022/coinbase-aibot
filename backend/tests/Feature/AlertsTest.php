<?php

namespace Tests\Feature;

use App\Models\BotAlert;
use App\Models\User;
use App\Services\Alerts\BotMonitor;
use App\Services\EngineRepository;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlertsTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = tempnam(sys_get_temp_dir(), 'engine_');
        config(['database.connections.engine.database' => $this->path]);
        DB::purge('engine');
        DB::connection('engine')->unprepared(file_get_contents(base_path('../engine/btcopt/schema.sql')));
        DB::connection('engine')->table('ledger')->insert(['ts_ms' => 0, 'type' => 'deposit', 'amount_usd' => 10000]);
        $this->app->instance(EngineSource::class, new EngineRepository);
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'x', 'role' => 'owner']);
        User::create(['name' => 'Viewer', 'email' => 'viewer@example.com', 'password' => 'x', 'role' => 'viewer']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('engine');
        @unlink($this->path);
        parent::tearDown();
    }

    private function engineState(array $overrides = []): void
    {
        DB::connection('engine')->table('bot_state')->updateOrInsert(['id' => 1], $overrides + [
            'mode' => 'paper', 'status' => 'waiting_for_opportunity', 'running' => 1, 'connected' => 1,
            'balance_usd' => 10000, 'error' => null,
            'settings_json' => json_encode(['daily_loss_limit_hit' => false, 'daily_loss_limit_pct' => 0.05]),
            'updated_at_ms' => now()->getTimestampMs(),
        ]);
    }

    /** @return list<string> subjects of the emails sent so far */
    private function sent(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
    }

    private function monitor(): BotMonitor
    {
        return app(BotMonitor::class);
    }

    public function test_healthy_bot_sends_nothing(): void
    {
        $this->engineState();
        $this->assertSame(['all good'], $this->monitor()->run());
        $this->assertSame([], $this->sent());
    }

    public function test_engine_offline_waits_for_the_grace_period_then_emails_once_and_again_when_back(): void
    {
        $this->engineState(['updated_at_ms' => now()->subMinutes(10)->getTimestampMs()]);
        $this->monitor()->run();
        $this->assertSame([], $this->sent(), 'a quick restart must stay quiet');

        $this->travel(3)->minutes();
        $this->monitor()->run();
        $this->monitor()->run();
        $this->assertSame(['[BTC bot] ⚠ The bot has stopped running'], $this->sent());

        $this->engineState();
        $this->monitor()->run();
        $this->assertSame('[BTC bot] ✓ Back to normal: The bot has stopped running', $this->sent()[1]);
        $this->assertNotNull(BotAlert::first()->resolved_at);
    }

    public function test_a_problem_that_clears_within_the_grace_period_is_never_emailed(): void
    {
        $this->engineState(['connected' => 0]);
        $this->monitor()->run();
        $this->engineState();
        $this->monitor()->run();
        $this->assertSame([], $this->sent());
        $this->assertNotNull(BotAlert::where('key', 'market_disconnected')->first()->resolved_at);
    }

    public function test_daily_loss_limit_is_emailed_straight_away_to_owners_only(): void
    {
        $this->engineState(['running' => 0, 'settings_json' => json_encode(['daily_loss_limit_hit' => true, 'daily_loss_limit_pct' => 0.05])]);
        $this->monitor()->run();
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages[0]->getOriginalMessage();
        $this->assertSame('[BTC bot] ⚠ The bot stopped for today: daily loss limit reached', $email->getSubject());
        $this->assertSame(['owner@example.com'], array_map(fn ($a) => $a->getAddress(), $email->getTo()));
        $this->assertStringContainsString('(5% of the balance)', $email->getTextBody());
    }

    public function test_alert_emails_can_go_to_a_configured_list(): void
    {
        config(['alerts.emails' => ['client@example.com', 'dev@example.com']]);
        $this->assertSame(['client@example.com', 'dev@example.com'], BotMonitor::recipients());
    }

    public function test_bot_error_is_reported_with_the_bots_own_words(): void
    {
        $this->engineState(['status' => 'error', 'error' => 'exit not filled for trade 7; retrying']);
        $this->monitor()->run();
        $this->travel(3)->minutes();
        $this->engineState(['status' => 'error', 'error' => 'exit not filled for trade 7; retrying']);
        $this->monitor()->run();
        $this->assertSame(['[BTC bot] ⚠ The bot reports a problem'], $this->sent());
    }

    public function test_daily_summary(): void
    {
        $this->engineState();
        $this->assertTrue($this->monitor()->dailySummary());
        $body = app('mailer')->getSymfonyTransport()->messages()[0]->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('Bot: Running: watching the market and trading by itself', $body);
        $this->assertStringContainsString('Practice balance: $10,000.00', $body);
    }

    public function test_app_lists_alerts_and_health_endpoint_reflects_the_engine(): void
    {
        $this->engineState(['updated_at_ms' => now()->subMinutes(10)->getTimestampMs()]);
        $this->monitor()->run();
        $this->getJson('/api/v1/health')->assertStatus(503)->assertJson(['ok' => false]);
        $this->actingAs(User::where('role', 'viewer')->first())->getJson('/api/v1/alerts')->assertOk()
            ->assertJsonPath('open.0.key', 'engine_offline');

        $this->engineState();
        $this->getJson('/api/v1/health')->assertOk()->assertJson(['ok' => true, 'engine' => 'running']);
    }

    public function test_replay_mode_never_alerts(): void
    {
        $this->app->instance(EngineSource::class, new ReplayEngineSource(resource_path('demo/demo_session.json')));
        $this->assertSame(['skipped: replay mode'], $this->monitor()->run());
        $this->getJson('/api/v1/health')->assertOk()->assertJson(['engine' => 'replay']);
    }
}

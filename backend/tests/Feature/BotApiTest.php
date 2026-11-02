<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BotApiTest extends TestCase
{
    use RefreshDatabase;

    private string $enginePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enginePath = tempnam(sys_get_temp_dir(), 'engine_');
        config(['database.connections.engine.database' => $this->enginePath]);
        DB::purge('engine');
        // Same schema the Python engine creates (single source of truth).
        DB::connection('engine')->unprepared(file_get_contents(base_path('../engine/btcopt/schema.sql')));
        DB::connection('engine')->table('ledger')->insert(['ts_ms' => 1, 'type' => 'deposit', 'amount_usd' => 10000]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('engine');
        @unlink($this->enginePath);
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => "$role@example.com", 'password' => 'correct-horse-battery', 'role' => $role]);
    }

    private function writeState(int $updatedAtMs): void
    {
        DB::connection('engine')->table('bot_state')->insert([
            'id' => 1, 'mode' => 'paper', 'status' => 'waiting_for_opportunity', 'running' => 1, 'connected' => 1,
            'index_price' => 78000, 'confidence_call' => 0.0, 'confidence_put' => 0.0, 'balance_usd' => 10000,
            'allocation_usd' => 1000, 'settings_json' => json_encode(['confidence_threshold' => 0.97]),
            'updated_at_ms' => $updatedAtMs,
        ]);
    }

    private function trade(array $overrides): void
    {
        DB::connection('engine')->table('paper_trades')->insert(array_merge([
            'side' => 'CALL', 'instrument' => 'BTC-X-78000-C', 'contracts' => 0.5, 'requested_contracts' => 0.5,
            'allocation_usd' => 1000, 'signal_ms' => 1, 'entry_cost_usd' => 900, 'entry_fee_usd' => 10,
            'exit_fee_usd' => 10, 'holding_ms' => 14000, 'status' => 'closed', 'is_test' => 0,
        ], $overrides));
    }

    public function test_login_returns_token_and_rejects_bad_password(): void
    {
        $this->user('owner');

        $this->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => 'wrong'])
            ->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => 'correct-horse-battery'])
            ->assertOk()->assertJsonStructure(['token', 'user' => ['role']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login_failed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login']);
    }

    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $this->postJson('/api/v1/bot/start')->assertUnauthorized();
    }

    public function test_only_owner_can_control_bot(): void
    {
        $this->actingAs($this->user('viewer'))->postJson('/api/v1/bot/start')->assertForbidden();
        $this->assertSame(0, DB::connection('engine')->table('bot_commands')->count());

        $this->actingAs($this->user('owner'))->postJson('/api/v1/bot/emergency-stop')
            ->assertStatus(202)->assertJson(['status' => 'queued']);
        $this->assertSame('emergency_stop', DB::connection('engine')->table('bot_commands')->value('command'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'bot_command']);
    }

    public function test_dashboard_reports_offline_engine(): void
    {
        $this->writeState(now()->getTimestampMs() - 60_000);
        $this->actingAs($this->user('viewer'))->getJson('/api/v1/dashboard')
            ->assertOk()->assertJson(['bot_status' => 'engine_offline', 'engine_online' => false, 'mode' => 'paper']);
    }

    public function test_performance_excludes_test_trades_by_default(): void
    {
        $this->writeState(now()->getTimestampMs());
        $this->trade(['net_pnl_usd' => 50, 'exit_fill_ms' => 1]);
        $this->trade(['net_pnl_usd' => -100, 'exit_fill_ms' => 2, 'side' => 'PUT']);
        $this->trade(['net_pnl_usd' => -145, 'exit_fill_ms' => 3, 'is_test' => 1]);

        $this->actingAs($this->user('viewer'));
        $this->getJson('/api/v1/performance')->assertOk()->assertJson([
            'total_trades' => 2, 'winning_trades' => 1, 'losing_trades' => 1, 'actual_win_rate' => 0.5,
            'net_pnl_usd' => -50, 'call_trades' => 1, 'put_trades' => 1,
        ]);
        // Drawdown: peak 10,050 -> 9,950
        $this->assertEqualsWithDelta(100 / 10050, $this->getJson('/api/v1/performance')->json('max_drawdown_pct'), 1e-9);
        $this->getJson('/api/v1/performance?include_test=1')->assertJson(['total_trades' => 3]);
    }
}

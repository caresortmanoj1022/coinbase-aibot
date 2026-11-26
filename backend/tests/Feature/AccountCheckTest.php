<?php

namespace Tests\Feature;

use App\Models\BotAlert;
use App\Models\ExchangeConnection;
use App\Models\User;
use App\Services\Alerts\BotMonitor;
use App\Services\Coinbase\AccountCheck;
use App\Services\EngineRepository;
use App\Services\EngineSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountCheckTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = tempnam(sys_get_temp_dir(), 'engine_');
        config(['database.connections.engine.database' => $this->path, 'alerts.grace_seconds' => 0]);
        DB::purge('engine');
        DB::connection('engine')->unprepared(file_get_contents(base_path('../engine/btcopt/schema.sql')));
        DB::connection('engine')->table('bot_state')->insert(['id' => 1, 'mode' => 'paper', 'status' => 'stopped', 'running' => 0,
            'connected' => 1, 'updated_at_ms' => (int) (microtime(true) * 1000)]);
        $this->app->instance(EngineSource::class, new EngineRepository);
        Cache::flush();
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'x', 'role' => 'owner']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('engine');
        @unlink($this->path);
        parent::tearDown();
    }

    private function connect(): void
    {
        $out = file_get_contents(base_path('tests/fixtures/test-ec-private.pem'));
        ExchangeConnection::create(['user_id' => $this->owner->id, 'venue' => 'coinbase', 'key_name' => 'organizations/o/apiKeys/k',
            'private_key' => $out, 'permissions' => ['can_view' => true], 'verified_at' => now()]);
    }

    private array $account = ['positions' => [], 'orders' => []];

    private bool $faked = false;

    /** Sets what the fake Coinbase account returns; can be called again to change it. */
    private function fakeAccount(array $positions, array $orders = []): void
    {
        $this->account = ['positions' => $positions, 'orders' => $orders];
        if ($this->faked) {
            return;
        }
        $this->faked = true;
        Http::fake([
            'api.coinbase.com/api/v3/brokerage/cfm/positions' => fn () => Http::response(['positions' => $this->account['positions']]),
            'api.coinbase.com/api/v3/brokerage/orders/historical/batch*' => fn () => Http::response(['orders' => $this->account['orders'], 'has_next' => false]),
            'api.coinbase.com/api/v3/brokerage/cfm/balance_summary' => Http::response(['balance_summary' => [
                'futures_buying_power' => ['value' => '1234.50', 'currency' => 'USD'],
                'total_usd_balance' => ['value' => '1500', 'currency' => 'USD'],
            ]]),
        ]);
    }

    public function test_paper_trading_expects_no_real_position_and_only_reads(): void
    {
        $this->connect();
        $this->fakeAccount([['product_id' => 'BIT-28JUL23-CDE', 'side' => 'LONG', 'number_of_contracts' => '3']]);
        $this->artisan('account:check')->expectsOutputToContain('ok')->assertExitCode(0);
        $r = AccountCheck::latest();
        $this->assertSame(['ok', 0.0, 0.0, 1234.5], [$r['status'], $r['real_contracts'], $r['expected_contracts'], $r['futures_buying_power_usd']]);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $req) => $req->method() === 'GET' && str_starts_with($req->header('Authorization')[0], 'Bearer '));
        Http::assertSent(fn (Request $req) => str_contains($req->url(), 'order_status=OPEN&product_type=FUTURE'));
        $this->actingAs($this->owner)->getJson('/api/v1/coinbase/account-check')->assertOk()
            ->assertJson(['status' => 'ok', 'product_id' => 'BIP-20DEC30-CDE'])->assertJsonMissingPath('checked_at_ts');
    }

    public function test_a_real_position_the_bot_did_not_open_is_alerted_and_clears(): void
    {
        $this->connect();
        $this->fakeAccount([['product_id' => 'BIP-20DEC30-CDE', 'side' => 'SHORT', 'number_of_contracts' => '2']],
            [['order_id' => 'o1', 'client_order_id' => 'c1', 'product_id' => 'BIP-20DEC30-CDE', 'side' => 'BUY', 'status' => 'OPEN']]);
        $r = app(AccountCheck::class)->run();
        $this->assertSame('mismatch', $r['status']);
        $this->assertSame(-2.0, $r['real_contracts']);
        $this->assertStringContainsString('SHORT 2 contract(s)', $r['message']);
        $this->assertStringContainsString('1 open BTC Perp order', $r['message']);

        $monitor = app(BotMonitor::class);
        $this->assertContains('notified: account_mismatch', $monitor->run());

        $this->fakeAccount([]);
        app(AccountCheck::class)->run();
        $this->assertContains('resolved: account_mismatch', $monitor->run());
        $this->assertNotNull(BotAlert::where('key', 'account_mismatch')->first()->resolved_at);
    }

    public function test_repeated_read_failures_alert_after_five_minutes(): void
    {
        $this->connect();
        Http::fake(['api.coinbase.com/*' => Http::response(['message' => 'unauthorized'], 401)]);
        $check = app(AccountCheck::class);
        $monitor = app(BotMonitor::class);
        for ($i = 0; $i < 4; $i++) {
            $check->run();
        }
        $this->assertNotContains('notified: account_check_failed', $monitor->run());
        $r = $check->run();
        $this->assertSame([5, 'failed'], [$r['failures'], $r['status']]);
        $this->assertContains('notified: account_check_failed', $monitor->run());
    }

    public function test_without_a_connected_key_nothing_is_called(): void
    {
        Http::fake();
        $this->assertSame('not_connected', app(AccountCheck::class)->run()['status']);
        Http::assertNothingSent();
    }
}

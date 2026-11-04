<?php

namespace Tests\Feature;

use App\Models\ExchangeConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerpMarketTest extends TestCase
{
    use RefreshDatabase;

    private function fakeMarket(): void
    {
        Http::fake([
            'api.coinbase.com/api/v3/brokerage/market/products/BIP-20DEC30-CDE' => Http::response([
                'product_id' => 'BIP-20DEC30-CDE', 'display_name' => 'BTC PERP', 'price' => '78575', 'base_min_size' => '1',
                'volume_24h' => '739096', 'trading_disabled' => false,
                'future_product_details' => ['venue' => 'cde', 'contract_size' => '0.01', 'funding_rate' => '0.000013',
                    'funding_interval' => '3600s', 'open_interest' => '186307', 'index_price' => '78572.6'],
            ]),
            'api.coinbase.com/api/v3/brokerage/market/product_book*' => Http::response([
                'pricebook' => ['product_id' => 'BIP-20DEC30-CDE', 'bids' => [['price' => '78580', 'size' => '987']],
                    'asks' => [['price' => '78590', 'size' => '21']], 'time' => '2026-11-04T11:34:42Z'],
            ]),
        ]);
    }

    private function user(string $role = 'viewer'): User
    {
        return User::create(['name' => $role, 'email' => "$role@example.com", 'password' => 'correct-horse-battery', 'role' => $role]);
    }

    public function test_snapshot_computes_costs_and_contract_value(): void
    {
        $this->fakeMarket();
        $res = $this->actingAs($this->user())->getJson('/api/v1/market/perp')->assertOk()
            ->assertJson(['product_id' => 'BIP-20DEC30-CDE', 'venue' => 'CDE', 'bid' => 78580, 'ask' => 78590, 'contract_size_btc' => 0.01]);
        $mid = 78585;
        $this->assertEqualsWithDelta(10 / $mid, $res->json('spread_pct'), 1e-12);
        $this->assertEqualsWithDelta(10 / $mid + 2 * 0.0005, $res->json('round_trip_cost_pct'), 1e-12);
        $this->assertEqualsWithDelta(785.85, $res->json('contract_notional_usd'), 1e-6);
        $this->assertStringContainsString('to confirm', $res->json('fee_source'));
    }

    public function test_connected_account_fee_is_used(): void
    {
        $this->fakeMarket();
        $owner = $this->user('owner');
        ExchangeConnection::create(['user_id' => $owner->id, 'venue' => 'coinbase', 'key_name' => 'organizations/o/apiKeys/k',
            'private_key' => 'x', 'permissions' => ['can_view' => true], 'fee_tier' => ['taker_fee_rate' => '0.0003'], 'verified_at' => now()]);
        $res = $this->actingAs($owner)->getJson('/api/v1/market/perp')->assertOk();
        $this->assertEqualsWithDelta(0.0003, $res->json('fee_per_side'), 1e-12);
        $this->assertSame('your Coinbase account', $res->json('fee_source'));
    }

    public function test_coinbase_outage_returns_clear_error(): void
    {
        Cache::flush();
        Http::fake(['api.coinbase.com/*' => Http::response([], 503)]);
        $this->actingAs($this->user())->getJson('/api/v1/market/perp')->assertStatus(502)
            ->assertJson(['message' => 'Coinbase market data is not available right now.']);
    }

    public function test_requires_login(): void
    {
        $this->getJson('/api/v1/market/perp')->assertUnauthorized();
    }
}

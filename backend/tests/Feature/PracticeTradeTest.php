<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PracticeTradeTest extends TestCase
{
    use RefreshDatabase;

    /** Coinbase public BTC Perp data; each call to product_book returns the next bid / ask pair. */
    private function fakeBook(array $quotes): void
    {
        $seq = Http::sequence();
        foreach ($quotes as [$bid, $ask]) {
            $seq->push(['pricebook' => ['bids' => [['price' => (string) $bid, 'size' => '5']], 'asks' => [['price' => (string) $ask, 'size' => '5']],
                'time' => '2026-11-11T10:00:00Z']]);
        }
        Http::fake([
            'api.coinbase.com/api/v3/brokerage/market/products/*' => Http::response(['product_id' => 'BIP-20DEC30-CDE', 'price' => '80000',
                'base_min_size' => '1', 'future_product_details' => ['contract_size' => '0.01', 'venue' => 'cde']]),
            'api.coinbase.com/api/v3/brokerage/market/product_book*' => $seq,
        ]);
    }

    private function user(string $email = 'viewer@example.com'): User
    {
        return User::create(['name' => 'u', 'email' => $email, 'password' => 'correct-horse-battery', 'role' => 'viewer']);
    }

    public function test_call_buys_at_ask_and_sells_at_bid_with_fees_both_sides(): void
    {
        $this->fakeBook([[80000, 80010], [80090, 80100]]);
        $u = $this->user();
        $this->travelTo(now());
        $t = $this->actingAs($u)->postJson('/api/v1/practice/trades', ['side' => 'CALL', 'amount_usd' => 1000, 'hold_seconds' => 15])
            ->assertCreated()->json('trade');
        $this->assertSame(80010.0, (float) $t['entry_price']);

        $this->getJson('/api/v1/practice/trades/'.$t['id'])->assertJson(['trade' => ['status' => 'open']]);
        $this->travel(16)->seconds();
        $done = $this->getJson('/api/v1/practice/trades/'.$t['id'])->assertOk()->json('trade');

        $btc = 1000 / 80010;
        $gross = $btc * (80090 - 80010);
        $fees = 0.0005 * (1000 + $btc * 80090);
        $this->assertSame('closed', $done['status']);
        $this->assertSame(80090.0, (float) $done['exit_price']);
        $this->assertEqualsWithDelta($gross - $fees, $done['net_pnl_usd'], 1e-6);
        $this->assertEqualsWithDelta(10000 + $gross - $fees, $this->getJson('/api/v1/practice')->json('balance_usd'), 0.01);
    }

    public function test_put_sells_at_bid_and_loses_when_btc_rises(): void
    {
        $this->fakeBook([[80000, 80010], [80050, 80060]]);
        $u = $this->user();
        $this->travelTo(now());
        $id = $this->actingAs($u)->postJson('/api/v1/practice/trades', ['side' => 'PUT', 'amount_usd' => 500, 'hold_seconds' => 30])->json('trade.id');
        $this->travel(31)->seconds();
        $t = $this->getJson('/api/v1/practice')->assertOk()->json('recent.0');   // overdue trades settle on the overview too
        $this->assertSame($id, $t['id']);
        $this->assertSame(80000.0, (float) $t['entry_price']);
        $this->assertSame(80060.0, (float) $t['exit_price']);
        $this->assertLessThan(0, $t['net_pnl_usd']);
        $this->assertSame(1, $this->getJson('/api/v1/practice')->json('stats.losses'));
    }

    public function test_one_open_trade_limits_and_users_are_separate(): void
    {
        $this->fakeBook([[80000, 80010], [80000, 80010], [80000, 80010]]);
        $a = $this->user('a@example.com');
        $b = $this->user('b@example.com');
        $id = $this->actingAs($a)->postJson('/api/v1/practice/trades', ['side' => 'CALL', 'amount_usd' => 100, 'hold_seconds' => 15])->json('trade.id');
        $this->postJson('/api/v1/practice/trades', ['side' => 'PUT', 'amount_usd' => 100, 'hold_seconds' => 15])->assertStatus(409);
        $this->postJson('/api/v1/practice/trades', ['side' => 'UP', 'amount_usd' => 50000, 'hold_seconds' => 7])
            ->assertStatus(422)->assertJsonValidationErrors(['side', 'amount_usd', 'hold_seconds']);
        $this->postJson('/api/v1/practice/reset')->assertStatus(409);

        $this->actingAs($b)->getJson('/api/v1/practice/trades/'.$id)->assertNotFound();
        $this->getJson('/api/v1/practice')->assertJson(['balance_usd' => 10000, 'open' => null]);
    }

    public function test_reset_and_login_required(): void
    {
        $this->getJson('/api/v1/practice')->assertUnauthorized();
        $this->fakeBook([[80000, 80010], [79000, 79010]]);
        $u = $this->user();
        $this->travelTo(now());
        $this->actingAs($u)->postJson('/api/v1/practice/trades', ['side' => 'CALL', 'amount_usd' => 1000, 'hold_seconds' => 15]);
        $this->travel(20)->seconds();
        $this->assertLessThan(10000, $this->getJson('/api/v1/practice')->json('balance_usd'));
        $this->postJson('/api/v1/practice/reset')->assertOk();
        $this->getJson('/api/v1/practice')->assertJson(['balance_usd' => 10000, 'stats' => ['trades' => 0]]);
    }

    public function test_coinbase_outage_refuses_new_trade(): void
    {
        Http::fake(['*' => Http::response([], 500)]);
        $this->actingAs($this->user())->postJson('/api/v1/practice/trades', ['side' => 'CALL', 'amount_usd' => 100, 'hold_seconds' => 15])
            ->assertStatus(502);
        $this->getJson('/api/v1/practice')->assertJson(['stats' => ['trades' => 0], 'open' => null]);
    }
}

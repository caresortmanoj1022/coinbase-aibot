<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Coinbase\CoinbaseClient;
use App\Services\Coinbase\CoinbaseJwt;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use App\Services\Wallet\WalletService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_NAME = 'organizations/org-1/apiKeys/key-1';

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(EngineSource::class, new ReplayEngineSource(resource_path('demo/demo_session.json')));
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => "$role@example.com", 'password' => 'correct-horse-battery', 'role' => $role]);
    }

    private function connect(): void
    {
        // Throwaway key pair used only by these tests (tests/fixtures).
        $pem = file_get_contents(base_path('tests/fixtures/test-ec-private.pem'));
        $this->publicKey = file_get_contents(base_path('tests/fixtures/test-ec-public.pem'));
        $this->app->instance(WalletService::class, new WalletService(
            new CoinbaseClient(new CoinbaseJwt(self::KEY_NAME, $pem), 'https://api.coinbase.com'),
        ));
    }

    private function fakeCoinbase(): void
    {
        Http::fake([
            'api.coinbase.com/v2/accounts?page=2' => Http::response(['data' => [
                ['id' => 'acc-eth', 'type' => 'wallet', 'currency' => ['code' => 'ETH', 'name' => 'Ethereum'], 'balance' => ['amount' => '0.00000000', 'currency' => 'ETH']],
            ], 'pagination' => ['next_uri' => null]]),
            'api.coinbase.com/v2/accounts/acc-btc/addresses' => Http::response(['data' => [
                ['address' => 'bc1qexampleaddressfromcoinbase', 'network' => 'bitcoin', 'name' => 'BTC address', 'created_at' => '2026-11-01T10:00:00Z'],
                ['address' => null],
            ]]),
            'api.coinbase.com/v2/accounts/acc-btc/transactions' => Http::response(['data' => [
                ['id' => 'tx1', 'type' => 'send', 'status' => 'completed', 'amount' => ['amount' => '0.01', 'currency' => 'BTC'],
                    'native_amount' => ['amount' => '780.00', 'currency' => 'USD'], 'created_at' => '2026-11-01T10:00:00Z',
                    'network' => ['network_name' => 'bitcoin', 'hash' => 'abc123'], 'to' => ['address' => 'bc1qother']],
            ]]),
            'api.coinbase.com/v2/accounts' => Http::response(['data' => [
                ['id' => 'acc-btc', 'type' => 'wallet', 'primary' => true, 'currency' => ['code' => 'BTC', 'name' => 'Bitcoin'], 'balance' => ['amount' => '0.01000000', 'currency' => 'BTC']],
                ['id' => 'acc-usdc', 'type' => 'wallet', 'currency' => ['code' => 'USDC', 'name' => 'USD Coin'], 'balance' => ['amount' => '250.00', 'currency' => 'USDC']],
                ['id' => 'acc-fiat', 'type' => 'fiat', 'currency' => ['code' => 'USD', 'name' => 'US Dollar'], 'balance' => ['amount' => '5.00', 'currency' => 'USD']],
            ], 'pagination' => ['next_uri' => '/v2/accounts?page=2']]),
        ]);
    }

    public function test_not_connected_shows_no_addresses(): void
    {
        $this->actingAs($this->user('owner'))->getJson('/api/v1/wallet')
            ->assertOk()->assertJson(['connected' => false])->assertJsonMissingPath('accounts');
        $this->getJson('/api/v1/wallet/acc-btc/addresses')->assertStatus(502);
    }

    public function test_viewer_cannot_see_wallet(): void
    {
        $this->actingAs($this->user('viewer'))->getJson('/api/v1/wallet')->assertForbidden();
        $this->getJson('/api/v1/wallet/acc-btc/addresses')->assertForbidden();
    }

    public function test_balances_signed_requests_and_pagination(): void
    {
        $this->connect();
        $this->fakeCoinbase();

        $res = $this->actingAs($this->user('owner'))->getJson('/api/v1/wallet')->assertOk();
        // Fiat account dropped, zero ETH dropped, core assets first.
        $this->assertSame(['BTC', 'USDC'], array_column($res->json('accounts'), 'code'));
        $this->assertEqualsWithDelta(250.0, $res->json('accounts.1.usd_estimate'), 1e-9);

        Http::assertSent(function (HttpRequest $req) {
            $this->assertSame('GET', $req->method());
            $jwt = substr($req->header('Authorization')[0], 7);
            $claims = JWT::decode($jwt, new Key($this->publicKey, 'ES256'));
            $this->assertSame('cdp', $claims->iss);
            $this->assertSame(self::KEY_NAME, $claims->sub);
            $this->assertSame('GET api.coinbase.com/v2/accounts', $claims->uri);
            $this->assertLessThanOrEqual(120, $claims->exp - $claims->nbf);

            return true;
        });
        Http::assertSent(fn (HttpRequest $req) => str_ends_with($req->url(), '/v2/accounts?page=2'));
    }

    public function test_addresses_come_only_from_coinbase_with_qr(): void
    {
        $this->connect();
        $this->fakeCoinbase();
        $this->actingAs($this->user('owner'));

        $addresses = $this->getJson('/api/v1/wallet/acc-btc/addresses')->assertOk()->json('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('bc1qexampleaddressfromcoinbase', $addresses[0]['address']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $addresses[0]['qr']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet_addresses_viewed']);
    }

    public function test_unknown_account_is_refused_without_calling_coinbase(): void
    {
        $this->connect();
        $this->fakeCoinbase();
        $this->actingAs($this->user('owner'))->getJson('/api/v1/wallet/acc-other/addresses')
            ->assertStatus(502)->assertJson(['message' => 'That wallet was not found in your Coinbase account.']);
        Http::assertNotSent(fn (HttpRequest $req) => str_contains($req->url(), 'acc-other'));
    }

    public function test_transactions_are_mapped(): void
    {
        $this->connect();
        $this->fakeCoinbase();
        $tx = $this->actingAs($this->user('owner'))->getJson('/api/v1/wallet/acc-btc/transactions')->assertOk()->json('transactions.0');
        $this->assertSame(['send', 'completed', '0.01', 'BTC', 'abc123', 'bc1qother'],
            [$tx['type'], $tx['status'], $tx['amount'], $tx['currency'], $tx['hash'], $tx['address']]);
    }

    public function test_rejected_key_gives_clear_message(): void
    {
        $this->connect();
        Http::fake(['api.coinbase.com/*' => Http::response(['errors' => []], 401)]);
        $this->actingAs($this->user('owner'))->getJson('/api/v1/wallet')
            ->assertStatus(502)->assertJsonFragment(['message' => 'Coinbase did not accept the API key. Check that it is active and has the View permission.']);
    }
}

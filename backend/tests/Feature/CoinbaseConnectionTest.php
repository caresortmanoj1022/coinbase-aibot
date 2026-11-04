<?php

namespace Tests\Feature;

use App\Models\ExchangeConnection;
use App\Models\User;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoinbaseConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_NAME = 'organizations/org-1/apiKeys/key-abcd1234';

    private string $pem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(EngineSource::class, new ReplayEngineSource(resource_path('demo/demo_session.json')));
        // Throwaway key pair used only by tests (tests/fixtures).
        $this->pem = file_get_contents(base_path('tests/fixtures/test-ec-private.pem'));
    }

    private function owner(): User
    {
        return User::create(['name' => 'o', 'email' => 'o@example.com', 'password' => 'correct-horse-battery', 'role' => 'owner']);
    }

    private function fakePermissions(array $perms): void
    {
        Http::fake([
            'api.coinbase.com/api/v3/brokerage/key_permissions' => Http::response($perms + ['portfolio_uuid' => 'pf-1', 'portfolio_type' => 'DEFAULT']),
            'api.coinbase.com/api/v3/brokerage/transaction_summary*' => Http::response(['fee_tier' => ['pricing_tier' => 'Advanced 1', 'taker_fee_rate' => '0.0005', 'maker_fee_rate' => '0.0002']]),
            'api.coinbase.com/v2/accounts' => Http::response(['data' => [
                ['id' => 'acc-btc', 'type' => 'wallet', 'currency' => ['code' => 'BTC', 'name' => 'Bitcoin'], 'balance' => ['amount' => '0.01', 'currency' => 'BTC']],
            ], 'pagination' => ['next_uri' => null]]),
        ]);
    }

    private function connect(array $overrides = [])
    {
        return $this->postJson('/api/v1/coinbase/connection', $overrides + [
            'key_name' => self::KEY_NAME, 'private_key' => $this->pem, 'password' => 'correct-horse-battery',
        ]);
    }

    public function test_view_only_key_is_checked_stored_encrypted_and_never_returned(): void
    {
        $this->fakePermissions(['can_view' => true, 'can_trade' => false, 'can_transfer' => false]);
        $res = $this->actingAs($this->owner())->connect()->assertCreated()
            ->assertJson(['connected' => true, 'key' => '…/apiKeys/…1234', 'permissions' => ['can_view' => true, 'can_trade' => false, 'can_transfer' => false]])
            ->assertJsonPath('fee_tier.taker_fee_rate', '0.0005');
        $this->assertStringNotContainsString('PRIVATE KEY', $res->getContent());

        $raw = DB::table('exchange_connections')->value('private_key');
        $this->assertStringNotContainsString('PRIVATE KEY', $raw);
        // Stored with normalised line endings.
        $this->assertSame(trim(str_replace("\r\n", "\n", $this->pem)), trim(ExchangeConnection::coinbase()->private_key));

        Http::assertSent(function (HttpRequest $req) {
            if (! str_contains($req->url(), 'key_permissions')) {
                return false;
            }
            $public = file_get_contents(base_path('tests/fixtures/test-ec-public.pem'));
            $claims = JWT::decode(substr($req->header('Authorization')[0], 7), new Key($public, 'ES256'));

            return $claims->uri === 'GET api.coinbase.com/api/v3/brokerage/key_permissions' && $claims->sub === self::KEY_NAME;
        });
        $this->assertDatabaseHas('audit_logs', ['action' => 'coinbase_connected']);
        $this->assertDatabaseMissing('audit_logs', ['data' => $this->pem]);
    }

    public function test_pasted_key_with_escaped_newlines_is_accepted(): void
    {
        $this->fakePermissions(['can_view' => true, 'can_trade' => false, 'can_transfer' => false]);
        $this->actingAs($this->owner())->connect(['private_key' => str_replace("\n", '\n', $this->pem)])->assertCreated();
    }

    public function test_keys_that_can_trade_or_transfer_are_refused(): void
    {
        $this->actingAs($this->owner());
        foreach ([['can_trade' => true, 'can_transfer' => false], ['can_trade' => false, 'can_transfer' => true]] as $perms) {
            $this->fakePermissions(['can_view' => true] + $perms);
            $this->connect()->assertStatus(422)->assertJsonFragment(['message' => 'For now the key must be View only, but this key can also trade or move funds. Delete it in Coinbase and create a new key with only View ticked.']);
        }
        $this->assertNull(ExchangeConnection::coinbase());
    }

    public function test_ed25519_key_and_bad_key_name_are_refused_without_calling_coinbase(): void
    {
        Http::fake();
        $this->actingAs($this->owner());
        $this->connect(['private_key' => "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----"])->assertStatus(422);
        $this->connect(['key_name' => 'my-key'])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_wrong_app_password_and_viewer_are_refused(): void
    {
        Http::fake();
        $this->actingAs($this->owner())->connect(['password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors('password');

        $viewer = User::create(['name' => 'v', 'email' => 'v@example.com', 'password' => 'correct-horse-battery', 'role' => 'viewer']);
        $this->actingAs($viewer)->getJson('/api/v1/coinbase/connection')->assertForbidden();
        $this->actingAs($viewer)->connect()->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_wallet_uses_connected_key_and_disconnect_removes_it(): void
    {
        $this->fakePermissions(['can_view' => true, 'can_trade' => false, 'can_transfer' => false]);
        $this->actingAs($this->owner())->connect()->assertCreated();
        $this->getJson('/api/v1/wallet')->assertOk()->assertJson(['connected' => true])->assertJsonPath('accounts.0.code', 'BTC');

        $this->deleteJson('/api/v1/coinbase/connection')->assertOk()->assertJson(['connected' => false]);
        $this->assertNull(ExchangeConnection::coinbase());
        $this->assertDatabaseHas('audit_logs', ['action' => 'coinbase_disconnected']);
    }
}

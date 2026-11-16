<?php

namespace Tests\Feature;

use App\Models\ExchangeConnection;
use App\Models\TradingSetting;
use App\Models\User;
use App\Services\EngineRepository;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = ['confidence_threshold' => 0.8, 'allocation_pct' => 0.05, 'stop_loss_pct' => 0.02,
        'max_hold_seconds' => 3600, 'daily_loss_limit_pct' => 0.04, 'instrument' => 'btc_perp', 'order_type' => 'limit',
        'password' => 'correct-horse-battery'];

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => "$role@example.com", 'password' => 'correct-horse-battery', 'role' => $role]);
    }

    private function replay(): void
    {
        $this->app->instance(EngineSource::class, new ReplayEngineSource(resource_path('demo/demo_session.json')));
    }

    public function test_defaults_match_the_client_brief(): void
    {
        $this->replay();
        $this->actingAs($this->user('viewer'))->getJson('/api/v1/settings')->assertOk()
            ->assertJson(['settings' => ['confidence_threshold' => 0.97, 'allocation_pct' => 0.1, 'stop_loss_pct' => 0.03,
                'max_hold_seconds' => 15, 'instrument' => 'btc_options', 'order_type' => 'market'],
                'fixed_rules' => ['leverage' => 1, 'max_open_positions' => 1]]);
    }

    public function test_owner_changes_settings_with_password_and_it_is_audited(): void
    {
        $this->replay();
        $this->actingAs($this->user('owner'))->putJson('/api/v1/settings', self::VALID)->assertOk()
            ->assertJson(['settings' => ['instrument' => 'btc_perp', 'max_hold_seconds' => 3600], 'sent_to_engine' => false]);
        $this->assertSame('limit', TradingSetting::current()->order_type);
        $log = DB::table('audit_logs')->where('action', 'settings_changed')->first();
        $data = json_decode($log->data, true);
        $this->assertEquals(0.97, $data['before']['confidence_threshold']);
        $this->assertEquals(0.8, $data['after']['confidence_threshold']);
    }

    public function test_wrong_password_viewer_and_out_of_range_values_are_refused(): void
    {
        $this->replay();
        $this->actingAs($this->user('owner'))->putJson('/api/v1/settings', ['password' => 'wrong'] + self::VALID)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/v1/settings', ['allocation_pct' => 0.5, 'confidence_threshold' => 1.2, 'instrument' => 'eth'] + self::VALID)
            ->assertStatus(422)->assertJsonValidationErrors(['allocation_pct', 'confidence_threshold', 'instrument']);
        $this->actingAs($this->user('viewer'))->putJson('/api/v1/settings', self::VALID)->assertForbidden();
        $this->assertEquals(0.97, TradingSetting::current()->confidence_threshold);
    }

    public function test_live_engine_receives_changed_settings(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'engine_');
        config(['database.connections.engine.database' => $path]);
        DB::purge('engine');
        DB::connection('engine')->unprepared(file_get_contents(base_path('../engine/btcopt/schema.sql')));
        $this->app->instance(EngineSource::class, new EngineRepository);

        $this->actingAs($this->user('owner'))->putJson('/api/v1/settings', self::VALID)->assertOk()->assertJson(['sent_to_engine' => true]);
        $cmd = DB::connection('engine')->table('bot_commands')->first();
        $this->assertSame('settings_changed', $cmd->command);
        $this->assertSame(3600, json_decode($cmd->payload, true)['max_hold_seconds']);
        $this->assertArrayNotHasKey('taker_fee_rate', json_decode($cmd->payload, true));

        // Once Coinbase is connected, the engine also gets the account's real fee rates.
        ExchangeConnection::create(['user_id' => User::first()->id, 'venue' => 'coinbase', 'key_name' => 'k', 'private_key' => 'p', 'verified_at' => now(),
            'permissions' => [], 'fee_tier' => ['taker_fee_rate' => '0.001', 'maker_fee_rate' => '0.0004']]);
        $this->artisan('engine:sync-settings')->assertSuccessful();
        $payload = json_decode(DB::connection('engine')->table('bot_commands')->orderByDesc('id')->value('payload'), true);
        $this->assertSame(['0.001', '0.0004', 'limit'], [$payload['taker_fee_rate'], $payload['maker_fee_rate'], $payload['order_type']]);
        DB::disconnect('engine');
        @unlink($path);
    }

    public function test_btc_moves_are_served(): void
    {
        $this->replay();
        $res = $this->actingAs($this->user('viewer'))->getJson('/api/v1/studies/btc-moves')->assertOk();
        $this->assertSame('1 day', collect($res->json('holds'))->last()['label']);
    }
}

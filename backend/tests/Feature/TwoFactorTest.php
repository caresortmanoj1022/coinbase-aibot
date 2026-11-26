<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use App\Services\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PW = 'correct-horse-battery';

    private function owner(): User
    {
        return User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => self::PW, 'role' => 'owner']);
    }

    /** Sets two-step login up through the API and returns [secret, recovery codes]. */
    private function enable(User $user): array
    {
        $setup = $this->actingAs($user)->postJson('/api/v1/auth/two-factor/setup', ['password' => self::PW])->assertOk();
        $secret = str_replace(' ', '', $setup->json('secret'));
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('otpauth_url'));
        $this->assertStringContainsString('<svg', $setup->json('qr_svg'));
        $codes = $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => Totp::code($secret, Totp::step())])
            ->assertOk()->json('recovery_codes');
        $this->assertCount(8, $codes);

        return [$secret, $codes];
    }

    public function test_totp_matches_the_rfc_6238_reference_codes(): void
    {
        // RFC 6238 appendix B, SHA-1 secret "12345678901234567890", last 6 digits.
        $secret = Totp::base32Encode('12345678901234567890');
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $t => $code) {
            $this->assertSame($code, Totp::code($secret, Totp::step($t)));
        }
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
        $this->assertNotNull(Totp::verify($secret, '287 082', null, 59));
        $this->assertNotNull(Totp::verify($secret, '287082', null, 59 + 30), 'one step late is accepted');
        $this->assertNull(Totp::verify($secret, '287082', null, 59 + 90), 'three steps late is refused');
        $this->assertNull(Totp::verify($secret, '287082', 1, 59), 'an already used step is refused');
        $this->assertNull(Totp::verify($secret, 'abcdef', null, 59));
    }

    public function test_setup_needs_password_and_nothing_changes_until_a_code_confirms_it(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->postJson('/api/v1/auth/two-factor/setup', ['password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/two-factor/setup', ['password' => self::PW])->assertOk();
        $this->postJson('/api/v1/auth/two-factor/confirm', ['code' => '000000'])->assertStatus(422);
        $this->getJson('/api/v1/auth/two-factor')->assertOk()->assertJson(['enabled' => false]);
        // Unconfirmed: login still needs only the password.
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => self::PW])->assertOk();
        // The secret is stored encrypted, never in plain text.
        $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertStringNotContainsString(str_replace(' ', '', $user->fresh()->two_factor_secret), $raw);
    }

    public function test_login_needs_the_code_once_enabled_and_a_code_cannot_be_reused(): void
    {
        $user = $this->owner();
        [$secret] = $this->enable($user);
        $this->app['auth']->forgetGuards();

        $login = ['email' => 'owner@example.com', 'password' => self::PW];
        $this->postJson('/api/v1/auth/login', $login)->assertStatus(422)->assertJson(['two_factor_required' => true]);
        $this->postJson('/api/v1/auth/login', $login + ['code' => '123456'])->assertStatus(422)->assertJson(['two_factor_required' => true]);

        // The code used to confirm set-up cannot be used again; the next one works once.
        $now = Totp::code($secret, Totp::step());
        $this->postJson('/api/v1/auth/login', $login + ['code' => $now])->assertStatus(422);
        $next = Totp::code($secret, Totp::step() + 1);
        $this->postJson('/api/v1/auth/login', $login + ['code' => $next])->assertOk()
            ->assertJsonPath('user.two_factor_enabled', true)->assertJsonMissingPath('user.two_factor_secret');
        $this->postJson('/api/v1/auth/login', $login + ['code' => $next])->assertStatus(422);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'login_failed')->count());
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->owner();
        [, $codes] = $this->enable($user);
        $login = ['email' => 'owner@example.com', 'password' => self::PW, 'code' => strtoupper($codes[0])];
        $this->postJson('/api/v1/auth/login', $login)->assertOk();
        $this->postJson('/api/v1/auth/login', $login)->assertStatus(422);
        $this->actingAs($user->fresh())->getJson('/api/v1/auth/two-factor')->assertJson(['enabled' => true, 'recovery_codes_left' => 7]);
    }

    public function test_sensitive_actions_need_the_code_too(): void
    {
        $this->app->instance(EngineSource::class, new ReplayEngineSource(resource_path('demo/demo_session.json')));
        $user = $this->owner();
        [$secret] = $this->enable($user);
        $settings = ['confidence_threshold' => 0.9, 'allocation_pct' => 0.05, 'stop_loss_pct' => 0.02, 'max_hold_seconds' => 60,
            'daily_loss_limit_pct' => 0.05, 'instrument' => 'btc_perp', 'order_type' => 'market', 'password' => self::PW];

        $this->actingAs($user)->putJson('/api/v1/settings', $settings)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->putJson('/api/v1/settings', $settings + ['code' => Totp::code($secret, Totp::step() + 1)])->assertOk();
        $this->postJson('/api/v1/coinbase/connection', ['key_name' => 'k', 'private_key' => 'x', 'password' => self::PW])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'like', '%_failed')->count());
    }

    public function test_turning_it_off_needs_password_and_code(): void
    {
        $user = $this->owner();
        [$secret] = $this->enable($user);
        $this->actingAs($user)->postJson('/api/v1/auth/two-factor/setup', ['password' => self::PW])->assertStatus(409);
        $this->postJson('/api/v1/auth/two-factor/disable', ['password' => self::PW, 'code' => '000000'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/auth/two-factor/disable', ['password' => self::PW, 'code' => Totp::code($secret, Totp::step() + 1)])
            ->assertOk()->assertJson(['enabled' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => self::PW])->assertOk();
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'two_factor_disabled')->exists());
    }
}

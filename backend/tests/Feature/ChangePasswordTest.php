<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'generated-Pa55word';

    private function login(string $password, ?string $code = null): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => $password, 'code' => $code])
            ->assertOk()->json('token');
    }

    private function change(string $token, array $body)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/api/v1/auth/password', $body);
    }

    public function test_owner_changes_password_and_other_devices_are_signed_out(): void
    {
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => self::OLD, 'role' => 'owner']);
        $phone = $this->login(self::OLD);
        $laptop = $this->login(self::OLD);

        $this->change($phone, ['current_password' => self::OLD, 'password' => 'my-new-secret-1', 'password_confirmation' => 'my-new-secret-1'])
            ->assertOk()->assertJson(['other_devices_signed_out' => 1]);

        $this->app['auth']->forgetGuards();
        $this->withToken($phone)->getJson('/api/v1/auth/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($laptop)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => self::OLD])->assertStatus(422);
        $this->login('my-new-secret-1');
        $this->assertTrue(DB::table('audit_logs')->where('action', 'password_changed')->exists());
    }

    public function test_wrong_current_password_weak_or_unconfirmed_new_password_are_refused(): void
    {
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => self::OLD, 'role' => 'owner']);
        $t = $this->login(self::OLD);
        $this->change($t, ['current_password' => 'wrong', 'password' => 'my-new-secret-1', 'password_confirmation' => 'my-new-secret-1'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->change($t, ['current_password' => self::OLD, 'password' => 'short1', 'password_confirmation' => 'short1'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->change($t, ['current_password' => self::OLD, 'password' => 'onlyletterslong', 'password_confirmation' => 'onlyletterslong'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->change($t, ['current_password' => self::OLD, 'password' => 'my-new-secret-1', 'password_confirmation' => 'different-2'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->change($t, ['current_password' => self::OLD, 'password' => self::OLD, 'password_confirmation' => self::OLD])
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_with_two_step_login_the_code_is_needed(): void
    {
        $user = User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => self::OLD, 'role' => 'owner']);
        $secret = Totp::newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $t = $this->login(self::OLD, Totp::code($secret, Totp::step()));
        $body = ['current_password' => self::OLD, 'password' => 'my-new-secret-1', 'password_confirmation' => 'my-new-secret-1'];

        $this->change($t, $body)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->change($t, $body + ['code' => Totp::code($secret, Totp::step() + 1)])->assertOk();
    }
}

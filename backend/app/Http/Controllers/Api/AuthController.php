<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Security\Totp;
use App\Services\Security\TwoFactor;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            AuditLog::record($request, 'login_failed', ['email' => $data['email']]);
            throw ValidationException::withMessages(['email' => 'Invalid credentials.']);
        }

        $request->setUserResolver(fn () => $user);
        if ($user->hasTwoFactor()) {
            $code = $data['code'] ?? null;
            if ($code === null || trim($code) === '') {
                return $this->codeRequired('Enter the 6-digit code from your authenticator app.');
            }
            if (! TwoFactor::attempt($user, $code)) {
                AuditLog::record($request, 'login_failed', ['email' => $data['email'], 'reason' => 'two_factor_code']);

                return $this->codeRequired('That code is not correct. Codes change every 30 seconds.');
            }
        }

        $token = $user->createToken($data['device_name'] ?? 'app', ['*'], now()->addHours(12));
        AuditLog::record($request, 'login', ['two_factor' => $user->hasTwoFactor()]);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at,
            'user' => $user->profile(),
        ]);
    }

    private function codeRequired(string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'two_factor_required' => true,
            'errors' => ['code' => [$message]]], 422);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        AuditLog::record($request, 'logout');

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user()->profile());
    }

    /**
     * The signed-in user changes their own password. Needs the current password (and the authenticator
     * code when two-step login is on). Other devices are signed out; this one stays signed in.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],
        ], [
            'password.different' => 'The new password must be different from the current one.',
        ]);
        TwoFactor::confirm($request, $data['current_password'], $data['code'] ?? null, 'password_change', 'current_password');

        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();
        $current = $user->currentAccessToken();
        $keep = $current instanceof PersonalAccessToken ? $current->id : null;
        $signedOut = $user->tokens()->when($keep, fn ($q, $id) => $q->where('id', '!=', $id))->delete();
        AuditLog::record($request, 'password_changed', ['other_devices_signed_out' => $signedOut]);

        return response()->json(['ok' => true, 'other_devices_signed_out' => $signedOut]);
    }

    /* ---------------- two-step login ---------------- */

    public function twoFactorStatus(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'enabled' => $user->hasTwoFactor(),
            'enabled_at' => $user->two_factor_confirmed_at?->toIso8601String(),
            'recovery_codes_left' => $user->hasTwoFactor() ? count($user->two_factor_recovery_codes ?? []) : 0,
        ]);
    }

    /** Step 1: a new secret for the authenticator app. Nothing changes until a first code confirms it. */
    public function twoFactorSetup(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if ($user->hasTwoFactor()) {
            return response()->json(['message' => 'Two-step login is already on. Turn it off first to move it to a new phone.'], 409);
        }
        TwoFactor::confirm($request, $data['password'], null, 'two_factor_setup');

        $secret = Totp::newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        $uri = Totp::uri($secret, $user->email, config('app.name', 'BTC Bot'));
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri);

        return response()->json([
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'otpauth_url' => $uri,
            'qr_svg' => $svg,
        ]);
    }

    /** Step 2: the first code from the app switches two-step login on and returns the recovery codes. */
    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $user = $request->user();
        if ($user->hasTwoFactor()) {
            return response()->json(['message' => 'Two-step login is already on.'], 409);
        }
        if ($user->two_factor_secret === null) {
            return response()->json(['message' => 'Start the set-up first.'], 409);
        }
        $step = Totp::verify($user->two_factor_secret, $data['code']);
        if ($step === null) {
            AuditLog::record($request, 'two_factor_confirm_failed');
            throw ValidationException::withMessages(['code' => 'That code is not correct. Check the phone\'s time is set automatically, then try the newest code.']);
        }
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $codes = TwoFactor::newRecoveryCodes($user);
        AuditLog::record($request, 'two_factor_enabled');

        return response()->json(['enabled' => true, 'recovery_codes' => $codes]);
    }

    public function twoFactorDisable(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:32']]);
        $user = $request->user();
        if (! $user->hasTwoFactor()) {
            return response()->json(['enabled' => false]);
        }
        TwoFactor::confirm($request, $data['password'], $data['code'], 'two_factor_disable');
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        AuditLog::record($request, 'two_factor_disabled');

        return response()->json(['enabled' => false]);
    }

    public function twoFactorRecoveryCodes(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:32']]);
        $user = $request->user();
        if (! $user->hasTwoFactor()) {
            return response()->json(['message' => 'Two-step login is not on.'], 409);
        }
        TwoFactor::confirm($request, $data['password'], $data['code'], 'two_factor_recovery_codes');
        $codes = TwoFactor::newRecoveryCodes($user);
        AuditLog::record($request, 'two_factor_recovery_codes_renewed');

        return response()->json(['recovery_codes' => $codes]);
    }
}

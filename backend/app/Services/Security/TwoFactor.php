<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two-step login for the app (authenticator-app codes plus one-time recovery codes), and the
 * "confirm it's you" check used before sensitive actions (risk settings, Coinbase key, later live trading).
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    /** Checks a 6-digit code or a recovery code; uses it up so it cannot be replayed. */
    public static function attempt(User $user, ?string $code): bool
    {
        if (! $user->hasTwoFactor() || $code === null || trim($code) === '') {
            return false;
        }
        $step = Totp::verify($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }

        return self::useRecoveryCode($user, $code);
    }

    /** @return list<string> new plain codes, shown once; only their hashes are stored. */
    public static function newRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $codes[] = strtolower(Str::random(5).'-'.Str::random(5));
        }
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes)])->save();

        return $codes;
    }

    private static function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', strtolower(trim($code)));
        $left = $user->two_factor_recovery_codes ?? [];
        foreach ($left as $i => $stored) {
            if (hash_equals($stored, $hash)) {
                unset($left[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * "Confirm it's you" before a sensitive action: the app password, plus the authenticator code when
     * two-step login is on. Failures are written to the audit log under "$action_failed".
     */
    public static function confirm(Request $request, ?string $password, ?string $code, string $action, string $passwordField = 'password'): void
    {
        $user = $request->user();
        if (! Hash::check((string) $password, $user->password)) {
            AuditLog::record($request, $action.'_failed', ['reason' => 'password']);
            throw ValidationException::withMessages([$passwordField => 'Your app password is not correct.']);
        }
        if ($user->hasTwoFactor() && ! self::attempt($user, $code)) {
            AuditLog::record($request, $action.'_failed', ['reason' => 'two_factor_code']);
            throw ValidationException::withMessages(['code' => $code === null || trim($code) === ''
                ? 'Enter the 6-digit code from your authenticator app.'
                : 'The code from your authenticator app is not correct.']);
        }
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ExchangeConnection;
use App\Models\TradingSetting;
use App\Services\Coinbase\CoinbaseException;
use App\Services\Coinbase\KeyVerifier;
use App\Services\EngineSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The owner connects their own Coinbase account with a View-only key. The key is checked with
 * Coinbase, stored encrypted, and never returned.
 */
class CoinbaseConnectionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->ownerOnly($request);

        return response()->json($this->describe(ExchangeConnection::coinbase()));
    }

    public function store(Request $request, KeyVerifier $verifier, EngineSource $engine): JsonResponse
    {
        $this->ownerOnly($request);
        $data = $request->validate([
            'key_name' => ['required', 'string', 'max:255'],
            'private_key' => ['required', 'string', 'max:4000'],
            'password' => ['required', 'string'],
        ]);
        if (! Hash::check($data['password'], $request->user()->password)) {
            AuditLog::record($request, 'coinbase_connect_failed', ['reason' => 'password']);
            throw ValidationException::withMessages(['password' => 'Your app password is not correct.']);
        }

        $keyName = trim($data['key_name']);
        $pem = KeyVerifier::normalisePem($data['private_key']);
        try {
            $checked = $verifier->verify($keyName, $pem);
        } catch (CoinbaseException $e) {
            AuditLog::record($request, 'coinbase_connect_failed', ['reason' => $e->getMessage()]);

            return response()->json(['message' => $e->getMessage()], 422);
        }

        $connection = ExchangeConnection::updateOrCreate(
            ['user_id' => $request->user()->id, 'venue' => ExchangeConnection::VENUE_COINBASE],
            ['key_name' => $keyName, 'private_key' => $pem, 'permissions' => $checked['permissions'],
                'fee_tier' => $checked['fee_tier'], 'verified_at' => now()],
        );
        $this->forgetWalletCache();
        AuditLog::record($request, 'coinbase_connected', ['key' => $connection->maskedKeyName(), 'permissions' => $checked['permissions']]);
        if ($engine->acceptsCommands()) {
            // The paper bot starts charging the account's real fee rates.
            $engine->queueCommand('settings_changed', $request->user()->email, TradingSetting::current()->enginePayload());
        }

        return response()->json($this->describe($connection), 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->ownerOnly($request);
        ExchangeConnection::where('venue', ExchangeConnection::VENUE_COINBASE)->delete();
        $this->forgetWalletCache();
        AuditLog::record($request, 'coinbase_disconnected');

        return response()->json($this->describe(null));
    }

    private function describe(?ExchangeConnection $c): array
    {
        return $c === null ? ['connected' => false] : [
            'connected' => true,
            'key' => $c->maskedKeyName(),
            'permissions' => $c->permissions,
            'fee_tier' => $c->fee_tier,
            'verified_at' => $c->verified_at?->toIso8601String(),
        ];
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the account owner can connect Coinbase.');
    }

    private function forgetWalletCache(): void
    {
        Cache::forget('coinbase.accounts');
    }
}

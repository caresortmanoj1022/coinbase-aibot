<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Coinbase\CoinbaseException;
use App\Services\EngineSource;
use App\Services\Wallet\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The owner's own Coinbase wallet (read-only). Viewers cannot see it.
 */
class WalletController extends Controller
{
    /** Stablecoins valued 1:1 against USD for the estimate. */
    private const USD_STABLE = ['USDC', 'USDT', 'USD'];

    public function __construct(private readonly WalletService $wallet, private readonly EngineSource $engine) {}

    public function show(Request $request): JsonResponse
    {
        $this->ownerOnly($request);
        $state = $this->engine->state();
        $paper = ['balance_usd' => $state['balance_usd'] ?? null, 'replay' => (bool) ($state['replay'] ?? false)];

        if (! $this->wallet->connected()) {
            return response()->json(['connected' => false, 'paper' => $paper]);
        }

        return $this->guard(function () use ($state, $paper) {
            $btcUsd = $state['index_price'] ?? null;
            $accounts = array_map(function ($a) use ($btcUsd) {
                $amount = (float) $a['balance'];
                $a['usd_estimate'] = match (true) {
                    in_array($a['code'], self::USD_STABLE, true) => $amount,
                    $a['code'] === 'BTC' && $btcUsd => $amount * $btcUsd,
                    default => null,
                };

                return $a;
            }, $this->wallet->accounts());

            return response()->json([
                'connected' => true,
                'accounts' => $accounts,
                'usd_estimate_total' => array_sum(array_filter(array_column($accounts, 'usd_estimate'), 'is_numeric')),
                'paper' => $paper,
            ]);
        });
    }

    public function addresses(Request $request, string $account): JsonResponse
    {
        $this->ownerOnly($request);
        AuditLog::record($request, 'wallet_addresses_viewed', ['account' => $account]);

        return $this->guard(fn () => response()->json(['addresses' => $this->wallet->addresses($account)]));
    }

    public function transactions(Request $request, string $account): JsonResponse
    {
        $this->ownerOnly($request);

        return $this->guard(fn () => response()->json(['transactions' => $this->wallet->transactions($account)]));
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the account owner can view the wallet.');
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (CoinbaseException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PracticeTrade;
use App\Services\Coinbase\CoinbaseException;
use App\Services\Market\PerpMarket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Manual practice trading: the familiar "tap CALL or PUT, wait, see the result" flow, priced honestly with
 * live Coinbase BTC Perp bid / ask and fees. Practice money only; no order is ever sent to an exchange.
 */
class PracticeController extends Controller
{
    public function __construct(private readonly PerpMarket $market) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->settleDue($user->id);
        $closed = PracticeTrade::where('user_id', $user->id)->where('status', 'closed');
        $count = (clone $closed)->count();
        $wins = (clone $closed)->where('net_pnl_usd', '>', 0)->count();

        return response()->json([
            'starting_balance_usd' => PracticeTrade::STARTING_BALANCE,
            'balance_usd' => PracticeTrade::balanceFor($user->id),
            'holds' => PracticeTrade::HOLDS,
            'open' => PracticeTrade::where('user_id', $user->id)->where('status', 'open')->first()?->toApi(),
            'stats' => [
                'trades' => $count, 'wins' => $wins, 'losses' => $count - $wins,
                'win_rate' => $count ? $wins / $count : null,
                'net_pnl_usd' => round((float) (clone $closed)->sum('net_pnl_usd'), 2),
                'fees_usd' => round((float) (clone $closed)->sum('fees_usd'), 2),
            ],
            'recent' => PracticeTrade::where('user_id', $user->id)->where('status', 'closed')->latest('id')->limit(20)->get()
                ->map->toApi()->all(),
            'server_time_ms' => $this->nowMs(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->settleDue($user->id);
        $balance = PracticeTrade::balanceFor($user->id);
        $data = $request->validate([
            'side' => ['required', Rule::in(['CALL', 'PUT'])],
            'amount_usd' => ['required', 'numeric', 'min:10', 'max:'.max(10, $balance)],
            'hold_seconds' => ['required', 'integer', Rule::in(PracticeTrade::HOLDS)],
        ], ['amount_usd.max' => 'The amount cannot be more than your practice balance.']);
        if (PracticeTrade::where('user_id', $user->id)->where('status', 'open')->exists()) {
            return response()->json(['message' => 'Wait for your open trade to finish first.'], 409);
        }
        if ($balance < 10) {
            return response()->json(['message' => 'Your practice balance is used up. Reset it to start again.'], 422);
        }

        try {
            $snap = $this->market->fresh();
        } catch (CoinbaseException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
        if (! $snap['bid'] || ! $snap['ask'] || $snap['trading_disabled']) {
            return response()->json(['message' => 'BTC Perp has no live prices right now. Try again shortly.'], 503);
        }

        $now = $this->nowMs();
        $trade = PracticeTrade::create([
            'user_id' => $user->id, 'side' => $data['side'], 'product_id' => $snap['product_id'],
            'amount_usd' => round((float) $data['amount_usd'], 2), 'hold_seconds' => $data['hold_seconds'],
            'entry_price' => $data['side'] === 'CALL' ? $snap['ask'] : $snap['bid'],
            'entry_mid' => ($snap['bid'] + $snap['ask']) / 2, 'entry_at_ms' => $now,
            'exit_due_ms' => $now + $data['hold_seconds'] * 1000, 'fee_per_side' => $snap['fee_per_side'],
            'balance_before_usd' => $balance,
        ]);

        return response()->json(['trade' => $trade->toApi(), 'server_time_ms' => $now], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $trade = PracticeTrade::where('user_id', $request->user()->id)->findOrFail($id);
        if ($trade->status === 'open' && $this->nowMs() >= $trade->exit_due_ms) {
            try {
                $this->settle($trade);
            } catch (CoinbaseException $e) {
                return response()->json(['message' => $e->getMessage()], 502);
            }
        }

        return response()->json(['trade' => $trade->fresh()->toApi(), 'balance_usd' => PracticeTrade::balanceFor($request->user()->id),
            'server_time_ms' => $this->nowMs()]);
    }

    public function reset(Request $request): JsonResponse
    {
        $user = $request->user();
        if (PracticeTrade::where('user_id', $user->id)->where('status', 'open')->exists()) {
            return response()->json(['message' => 'Wait for your open trade to finish first.'], 409);
        }
        $n = PracticeTrade::where('user_id', $user->id)->delete();
        AuditLog::record($request, 'practice_reset', ['trades_removed' => $n]);

        return response()->json(['balance_usd' => PracticeTrade::STARTING_BALANCE]);
    }

    /** Settles any trade whose time is up (e.g. after the page was closed), at the current price. */
    private function settleDue(int $userId): void
    {
        $due = PracticeTrade::where('user_id', $userId)->where('status', 'open')->where('exit_due_ms', '<=', $this->nowMs())->first();
        if ($due) {
            try {
                $this->settle($due);
            } catch (CoinbaseException) {
                // Leave it open; it settles on the next request.
            }
        }
    }

    private function settle(PracticeTrade $trade): void
    {
        $snap = $this->market->fresh();
        DB::transaction(function () use ($trade, $snap) {
            $locked = PracticeTrade::lockForUpdate()->find($trade->id);
            if ($locked->status === 'open') {
                $locked->settle($snap, $this->nowMs());
            }
        });
    }

    private function nowMs(): int
    {
        return (int) now()->getTimestampMs();
    }
}

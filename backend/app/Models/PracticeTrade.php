<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A manual practice trade: the user taps CALL (BTC up) or PUT (BTC down), the position is held for a fixed
 * time, and it is settled at real Coinbase BTC Perp bid / ask prices with the fee on both sides. Practice
 * money only: nothing is sent to an exchange.
 */
class PracticeTrade extends Model
{
    public const STARTING_BALANCE = 10000.0;

    public const HOLDS = [15, 30, 60, 120, 300];

    protected $fillable = ['user_id', 'side', 'product_id', 'amount_usd', 'hold_seconds', 'entry_price', 'entry_mid',
        'entry_at_ms', 'exit_due_ms', 'exit_price', 'exit_mid', 'exit_at_ms', 'fee_per_side', 'gross_pnl_usd',
        'fees_usd', 'net_pnl_usd', 'balance_before_usd', 'balance_after_usd', 'status'];

    protected function casts(): array
    {
        return [
            'amount_usd' => 'float', 'entry_price' => 'float', 'entry_mid' => 'float', 'exit_price' => 'float',
            'exit_mid' => 'float', 'fee_per_side' => 'float', 'gross_pnl_usd' => 'float', 'fees_usd' => 'float',
            'net_pnl_usd' => 'float', 'balance_before_usd' => 'float', 'balance_after_usd' => 'float',
            'hold_seconds' => 'integer', 'entry_at_ms' => 'integer', 'exit_due_ms' => 'integer', 'exit_at_ms' => 'integer',
        ];
    }

    public static function balanceFor(int $userId): float
    {
        return round(self::STARTING_BALANCE + (float) static::where('user_id', $userId)->where('status', 'closed')->sum('net_pnl_usd'), 2);
    }

    /** Close at the given market snapshot: CALL sells at the bid, PUT buys back at the ask. */
    public function settle(array $snap, int $nowMs): void
    {
        $exit = $this->side === 'CALL' ? (float) $snap['bid'] : (float) $snap['ask'];
        $btc = $this->amount_usd / $this->entry_price;
        $gross = $this->side === 'CALL' ? $btc * ($exit - $this->entry_price) : $btc * ($this->entry_price - $exit);
        $fees = $this->fee_per_side * ($this->amount_usd + $btc * $exit);
        $net = $gross - $fees;
        $this->fill([
            'exit_price' => $exit, 'exit_mid' => ($snap['bid'] + $snap['ask']) / 2, 'exit_at_ms' => $nowMs,
            'gross_pnl_usd' => $gross, 'fees_usd' => $fees, 'net_pnl_usd' => $net,
            'balance_after_usd' => round($this->balance_before_usd + $net, 2), 'status' => 'closed',
        ])->save();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id, 'side' => $this->side, 'status' => $this->status, 'amount_usd' => $this->amount_usd,
            'hold_seconds' => $this->hold_seconds, 'entry_price' => $this->entry_price, 'entry_at_ms' => $this->entry_at_ms,
            'exit_due_ms' => $this->exit_due_ms, 'exit_price' => $this->exit_price, 'exit_at_ms' => $this->exit_at_ms,
            'settled_late_seconds' => $this->exit_at_ms ? max(0, intdiv($this->exit_at_ms - $this->exit_due_ms, 1000)) : null,
            'fee_per_side' => $this->fee_per_side, 'gross_pnl_usd' => $this->gross_pnl_usd, 'fees_usd' => $this->fees_usd,
            'net_pnl_usd' => $this->net_pnl_usd, 'balance_before_usd' => $this->balance_before_usd,
            'balance_after_usd' => $this->balance_after_usd,
        ];
    }
}

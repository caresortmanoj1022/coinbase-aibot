<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The owner's risk settings (one row). Leverage, open positions and live trading are fixed rules,
 * not settings: 1x, one position, live trading locked until Milestone 3.
 */
class TradingSetting extends Model
{
    public const EDITABLE = ['confidence_threshold', 'allocation_pct', 'stop_loss_pct', 'max_hold_seconds',
        'daily_loss_limit_pct', 'instrument', 'order_type'];

    public const INSTRUMENTS = ['btc_options', 'btc_perp'];

    public const ORDER_TYPES = ['market', 'limit'];

    protected $fillable = [...self::EDITABLE, 'updated_by'];

    /** New settings rows start on BTC Perp (the column default predates that decision). */
    protected $attributes = ['instrument' => 'btc_perp'];

    protected function casts(): array
    {
        return [
            'confidence_threshold' => 'float',
            'allocation_pct' => 'float',
            'stop_loss_pct' => 'float',
            'max_hold_seconds' => 'integer',
            'daily_loss_limit_pct' => 'float',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::create([])->refresh();
    }

    public function values(): array
    {
        return collect(self::EDITABLE)->mapWithKeys(fn ($k) => [$k => $this->{$k}])->all();
    }

    /**
     * What the engine receives: the settings plus the connected Coinbase account's real fee rates, so
     * paper trades on BTC Perp are charged what the owner would really pay.
     */
    public function enginePayload(): array
    {
        $fees = ExchangeConnection::coinbase()?->fee_tier ?? [];

        return $this->values() + array_filter([
            'taker_fee_rate' => $fees['taker_fee_rate'] ?? null,
            'maker_fee_rate' => $fees['maker_fee_rate'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }
}

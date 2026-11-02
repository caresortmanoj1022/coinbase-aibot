<?php

namespace App\Services;

use Illuminate\Support\Collection;

class PerformanceCalculator
{
    /**
     * @param  Collection<int, object>  $trades  closed trades (paper_trades rows)
     */
    public static function compute(Collection $trades, float $start, bool $includeTest, int $signalsEvaluated, int $signalsAccepted): array
    {
        $trades = $trades->sortBy('exit_fill_ms')->values();
        $equity = $start;
        $peak = $start;
        $maxDrawdown = 0.0;
        foreach ($trades as $t) {
            $equity += $t->net_pnl_usd;
            $peak = max($peak, $equity);
            if ($peak > 0) {
                $maxDrawdown = max($maxDrawdown, ($peak - $equity) / $peak);
            }
        }

        $wins = $trades->where('net_pnl_usd', '>', 0);
        $losses = $trades->where('net_pnl_usd', '<=', 0);
        $count = $trades->count();

        return [
            'source' => 'paper',
            'includes_test_trades' => $includeTest,
            'total_trades' => $count,
            'winning_trades' => $wins->count(),
            'losing_trades' => $losses->count(),
            'actual_win_rate' => $count ? $wins->count() / $count : null,
            'total_invested_usd' => (float) $trades->sum('entry_cost_usd'),
            'total_realised_profit_usd' => (float) $wins->sum('net_pnl_usd'),
            'total_realised_losses_usd' => (float) $losses->sum('net_pnl_usd'),
            'net_pnl_usd' => (float) $trades->sum('net_pnl_usd'),
            'total_fees_usd' => (float) $trades->sum(fn ($t) => $t->entry_fee_usd + $t->exit_fee_usd),
            'call_trades' => $trades->where('side', 'CALL')->count(),
            'put_trades' => $trades->where('side', 'PUT')->count(),
            'average_holding_ms' => $count ? $trades->avg('holding_ms') : null,
            'max_drawdown_pct' => $maxDrawdown,
            'starting_balance_usd' => $start,
            'strategy_equity_usd' => $equity,
            'compounding_growth_pct' => $start > 0 ? ($equity - $start) / $start : null,
            'exit_reasons' => $trades->countBy('exit_reason'),
            'signals_evaluated' => $signalsEvaluated,
            'signals_accepted' => $signalsAccepted,
        ];
    }
}

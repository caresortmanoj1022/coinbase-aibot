<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Read access to the paper-trading engine's database, plus the command queue the engine polls.
 * The engine is the only writer of state, trades and the ledger.
 */
class EngineRepository
{
    public const COMMANDS = ['start', 'stop', 'emergency_stop', 'test_trade'];

    /** Engine heartbeat older than this means the engine process is not running. */
    private const OFFLINE_AFTER_MS = 5000;

    private function db(): ConnectionInterface
    {
        return DB::connection('engine');
    }

    public function state(): ?array
    {
        $row = $this->db()->table('bot_state')->where('id', 1)->first();
        if ($row === null) {
            return null;
        }
        $state = (array) $row;
        foreach (['best_call_json', 'best_put_json', 'position_json', 'settings_json'] as $key) {
            $state[$key] = $state[$key] !== null ? json_decode($state[$key], true) : null;
        }
        $state['engine_online'] = (now()->getTimestampMs() - $state['updated_at_ms']) < self::OFFLINE_AFTER_MS;
        if (! $state['engine_online']) {
            $state['status'] = 'engine_offline';
        }

        return $state;
    }

    public function queueCommand(string $command, string $requestedBy): int
    {
        return $this->db()->table('bot_commands')->insertGetId([
            'command' => $command,
            'requested_by' => $requestedBy,
            'created_at_ms' => now()->getTimestampMs(),
        ]);
    }

    public function command(int $id): ?array
    {
        $row = $this->db()->table('bot_commands')->where('id', $id)->first();

        return $row ? (array) $row : null;
    }

    public function trades(bool $includeTest, int $perPage)
    {
        return $this->db()->table('paper_trades')
            ->when(! $includeTest, fn ($q) => $q->where('is_test', 0))
            ->whereIn('status', ['closed', 'exit_failed', 'open', 'closing'])
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function trade(int $id): ?array
    {
        $row = $this->db()->table('paper_trades')->where('id', $id)->first();

        return $row ? (array) $row : null;
    }

    public function initialDeposit(): float
    {
        return (float) $this->db()->table('ledger')->where('type', 'deposit')->orderBy('id')->value('amount_usd');
    }

    public function performance(bool $includeTest): array
    {
        $trades = $this->db()->table('paper_trades')
            ->where('status', 'closed')
            ->when(! $includeTest, fn ($q) => $q->where('is_test', 0))
            ->orderBy('exit_fill_ms')
            ->get();

        $start = $this->initialDeposit();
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
            'signals_evaluated' => $this->db()->table('signals')->count(),
            'signals_accepted' => $this->db()->table('signals')->where('accepted', 1)->count(),
        ];
    }
}

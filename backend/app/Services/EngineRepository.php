<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Read access to the paper-trading engine's database, plus the command queue the engine polls.
 * The engine is the only writer of state, trades and the ledger.
 */
class EngineRepository implements EngineSource
{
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

    public function acceptsCommands(): bool
    {
        return true;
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

    public function trades(bool $includeTest, int $perPage): LengthAwarePaginator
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

    public function performance(bool $includeTest): array
    {
        $trades = $this->db()->table('paper_trades')
            ->where('status', 'closed')
            ->when(! $includeTest, fn ($q) => $q->where('is_test', 0))
            ->get();
        $start = (float) $this->db()->table('ledger')->where('type', 'deposit')->orderBy('id')->value('amount_usd');

        return PerformanceCalculator::compute(
            $trades,
            $start,
            $includeTest,
            $this->db()->table('signals')->count(),
            $this->db()->table('signals')->where('accepted', 1)->count(),
        );
    }
}

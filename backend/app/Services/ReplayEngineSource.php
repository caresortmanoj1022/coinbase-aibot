<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Serves a session recorded from the paper engine (engine/tools/record_demo_session.py), for hosts
 * such as shared hosting that cannot run the engine. The timeline loops in real time; bot commands
 * are refused because no engine is attached.
 */
class ReplayEngineSource implements EngineSource
{
    private array $session;

    public function __construct(string $path)
    {
        if (! is_file($path)) {
            throw new RuntimeException("Replay session file not found: {$path}");
        }
        $this->session = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $this->session['timeline'] = array_values(array_filter(
            $this->session['timeline'],
            fn ($s) => ($s['index_usd'] ?? 0) > 0,
        ));
    }

    public function recordedAt(): string
    {
        return $this->session['recorded_at'];
    }

    public function state(): ?array
    {
        $timeline = $this->session['timeline'];
        if ($timeline === []) {
            return null;
        }
        $sample = $timeline[now()->getTimestamp() % count($timeline)];
        $balance = $this->balance();
        $settings = $this->session['settings'];

        return [
            'mode' => 'paper',
            'status' => $sample['status'],
            'running' => 1,
            'connected' => 1,
            'index_price' => $sample['index_usd'],
            'index_age_ms' => 0,
            'confidence_call' => $sample['confidence_call'],
            'confidence_put' => $sample['confidence_put'],
            'best_call_json' => $sample['best_call'],
            'best_put_json' => $sample['best_put'],
            'balance_usd' => $balance,
            'allocation_usd' => $balance * ($settings['allocation_pct'] ?? 0.10),
            'position_json' => null,
            'settings_json' => $settings,
            'error' => null,
            'updated_at_ms' => now()->getTimestampMs(),
            'engine_online' => true,
            'replay' => true,
            'recorded_at' => $this->recordedAt(),
        ];
    }

    public function acceptsCommands(): bool
    {
        return false;
    }

    public function queueCommand(string $command, string $requestedBy, ?array $payload = null): int
    {
        throw new RuntimeException('Replay mode does not accept bot commands.');
    }

    public function command(int $id): ?array
    {
        return null;
    }

    public function trades(bool $includeTest, int $perPage): LengthAwarePaginator
    {
        $items = $this->tradeRows($includeTest)->sortByDesc('id')->values();
        $page = Paginator::resolveCurrentPage();

        return new Paginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
    }

    public function trade(int $id): ?array
    {
        $trade = collect($this->session['trades'])->firstWhere('id', $id);

        return $trade ?: null;
    }

    public function performance(bool $includeTest): array
    {
        $signals = $this->session['signals'] ?? [];

        return PerformanceCalculator::compute(
            $this->tradeRows($includeTest)->where('status', 'closed')->map(fn ($t) => (object) $t),
            (float) $this->session['starting_balance_usd'],
            $includeTest,
            (int) ($signals['evaluated'] ?? 0),
            (int) ($signals['accepted'] ?? 0),
        );
    }

    public function marketHistory(int $seconds): array
    {
        $timeline = $this->session['timeline'];
        $n = count($timeline);
        if ($n === 0) {
            return [];
        }
        $count = min($seconds, $n);
        $cursor = now()->getTimestamp() % $n;
        $nowMs = now()->getTimestampMs();
        $out = [];
        for ($i = $count - 1; $i >= 0; $i--) {
            $sample = $timeline[(($cursor - $i) % $n + $n) % $n];
            $out[] = ['t_ms' => $nowMs - $i * 1000, 'price' => (float) $sample['index_usd']];
        }

        return $out;
    }

    private function tradeRows(bool $includeTest): Collection
    {
        return collect($this->session['trades'])->filter(fn ($t) => $includeTest || ! $t['is_test']);
    }

    private function balance(): float
    {
        $last = collect($this->session['trades'])->sortBy('id')->last();

        return (float) ($last['balance_after_usd'] ?? $this->session['starting_balance_usd']);
    }
}

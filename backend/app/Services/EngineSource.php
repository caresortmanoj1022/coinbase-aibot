<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Where the app gets bot state and trades from: the live paper engine (EngineRepository)
 * or a recorded session replay for hosts that cannot run the engine (ReplayEngineSource).
 */
interface EngineSource
{
    public const COMMANDS = ['start', 'stop', 'emergency_stop', 'test_trade'];

    public function state(): ?array;

    public function acceptsCommands(): bool;

    public function queueCommand(string $command, string $requestedBy, ?array $payload = null): int;

    public function command(int $id): ?array;

    public function trades(bool $includeTest, int $perPage): LengthAwarePaginator;

    public function trade(int $id): ?array;

    public function performance(bool $includeTest): array;

    /** @return list<array{t_ms: int, price: float}> BTC index samples, oldest first */
    public function marketHistory(int $seconds): array;
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\EngineSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BotController extends Controller
{
    public function __construct(private readonly EngineSource $engine) {}

    public function dashboard(): JsonResponse
    {
        $state = $this->engine->state();
        $perf = $this->engine->performance(includeTest: false);

        return response()->json([
            'mode' => 'paper',
            'replay' => (bool) ($state['replay'] ?? false),
            'recorded_at' => $state['recorded_at'] ?? null,
            'engine_online' => $state['engine_online'] ?? false,
            'market_data_connected' => (bool) ($state['connected'] ?? false),
            'exchange_account_connected' => false, // no Coinbase account connected in the prototype
            'bot_status' => $state['status'] ?? 'engine_offline',
            'available_balance_usd' => $state['balance_usd'] ?? null,
            'next_allocation_usd' => $state['allocation_usd'] ?? null,
            'btc_index_usd' => $state['index_price'] ?? null,
            'model_confidence' => [
                'call' => $state['confidence_call'] ?? null,
                'put' => $state['confidence_put'] ?? null,
                'threshold' => $state['settings_json']['confidence_threshold'] ?? null,
                'model_version' => $state['settings_json']['model_version'] ?? null,
            ],
            'total_realised_pnl_usd' => $perf['net_pnl_usd'],
            'total_trades' => $perf['total_trades'],
            'winning_trades' => $perf['winning_trades'],
            'losing_trades' => $perf['losing_trades'],
            'actual_win_rate' => $perf['actual_win_rate'],
            'error' => $state['error'] ?? null,
        ]);
    }

    public function show(): JsonResponse
    {
        $state = $this->engine->state();

        return response()->json([
            'bot_status' => $state['status'] ?? 'engine_offline',
            'running' => (bool) ($state['running'] ?? false),
            'settings' => $state['settings_json'] ?? null,
            'best_call' => $state['best_call_json'] ?? null,
            'best_put' => $state['best_put_json'] ?? null,
        ]);
    }

    public function command(Request $request, string $command): JsonResponse
    {
        $command = str_replace('-', '_', $command);
        abort_unless(in_array($command, EngineSource::COMMANDS, true), 404);
        abort_unless($request->user()->isOwner(), 403, 'Only the account owner can control the bot.');
        abort_unless($this->engine->acceptsCommands(), 409,
            'This test server shows a recorded session. Bot controls work when the live engine is connected.');

        $id = $this->engine->queueCommand($command, $request->user()->email);
        AuditLog::record($request, 'bot_command', ['command' => $command, 'command_id' => $id]);

        return response()->json(['command_id' => $id, 'status' => 'queued'], 202);
    }

    public function commandStatus(int $id): JsonResponse
    {
        $cmd = $this->engine->command($id);
        abort_if($cmd === null, 404);

        return response()->json($cmd);
    }

    public function marketHistory(Request $request): JsonResponse
    {
        $data = $request->validate(['seconds' => ['sometimes', 'integer', 'min:10', 'max:600']]);

        return response()->json(['samples' => $this->engine->marketHistory($data['seconds'] ?? 180)]);
    }

    public function activePosition(): JsonResponse
    {
        $state = $this->engine->state();

        return response()->json(['position' => $state['position_json'] ?? null]);
    }
}

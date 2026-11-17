<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BotAlert;
use App\Services\EngineSource;
use Illuminate\Http\JsonResponse;

class AlertController extends Controller
{
    /** Open problems and the latest cleared ones, for the app's alert banner. */
    public function index(): JsonResponse
    {
        return response()->json([
            'open' => BotAlert::whereNull('resolved_at')->latest('opened_at')->get()->map->toApi(),
            'recent' => BotAlert::whereNotNull('resolved_at')->latest('opened_at')->limit(10)->get()->map->toApi(),
        ]);
    }

    /**
     * Public health check for an outside uptime monitor: 200 when the website and the bot program are
     * running, 503 otherwise. Says nothing about balances or trades.
     */
    public function health(EngineSource $engine): JsonResponse
    {
        if (! $engine->acceptsCommands()) {
            return response()->json(['ok' => true, 'engine' => 'replay']);
        }
        $online = (bool) ($engine->state()['engine_online'] ?? false);

        return response()->json(['ok' => $online, 'engine' => $online ? 'running' : 'not running'], $online ? 200 : 503);
    }
}

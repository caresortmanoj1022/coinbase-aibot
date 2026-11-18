<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TradingSetting;
use App\Services\EngineSource;
use App\Services\Security\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function __construct(private readonly EngineSource $engine) {}

    public function show(): JsonResponse
    {
        return response()->json($this->describe(TradingSetting::current()));
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the account owner can change risk settings.');
        $data = $request->validate([
            'confidence_threshold' => ['required', 'numeric', 'between:0.5,0.99'],
            'allocation_pct' => ['required', 'numeric', 'between:0.01,0.25'],
            'stop_loss_pct' => ['required', 'numeric', 'between:0.005,0.2'],
            'max_hold_seconds' => ['required', 'integer', 'between:5,86400'],
            'daily_loss_limit_pct' => ['required', 'numeric', 'between:0.01,0.5'],
            'instrument' => ['required', Rule::in(TradingSetting::INSTRUMENTS)],
            'order_type' => ['required', Rule::in(TradingSetting::ORDER_TYPES)],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:32'],
        ]);
        TwoFactor::confirm($request, $data['password'], $data['code'] ?? null, 'settings_change');
        unset($data['password'], $data['code']);

        $settings = TradingSetting::current();
        $before = $settings->values();
        $settings->fill($data + ['updated_by' => $request->user()->id])->save();
        $after = $settings->refresh()->values();
        $changed = array_keys(array_filter($after, fn ($v, $k) => $before[$k] != $v, ARRAY_FILTER_USE_BOTH));
        AuditLog::record($request, 'settings_changed', [
            'before' => array_intersect_key($before, array_flip($changed)),
            'after' => array_intersect_key($after, array_flip($changed)),
        ]);

        $sent = false;
        if ($changed && $this->engine->acceptsCommands()) {
            $this->engine->queueCommand('settings_changed', $request->user()->email, $settings->enginePayload());
            $sent = true;
        }

        return response()->json($this->describe($settings) + ['changed' => $changed, 'sent_to_engine' => $sent]);
    }

    private function describe(TradingSetting $s): array
    {
        return [
            'settings' => $s->values(),
            'fixed_rules' => ['leverage' => 1, 'max_open_positions' => 1, 'live_trading' => 'locked until Milestone 3'],
            'engine_connected' => $this->engine->acceptsCommands(),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ];
    }
}

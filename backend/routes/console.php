<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('engine:sync-settings', function (App\Services\EngineSource $engine) {
    if (! $engine->acceptsCommands()) {
        $this->error('The engine is not accepting commands (replay mode).');

        return 1;
    }
    $payload = App\Models\TradingSetting::current()->enginePayload();
    $id = $engine->queueCommand('settings_changed', 'artisan', $payload);
    $this->info("Settings sent to the engine (command {$id}): ".json_encode($payload));

    return 0;
})->purpose('Send the saved risk settings and Coinbase fee rates to the paper engine');

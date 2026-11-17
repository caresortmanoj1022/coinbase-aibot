<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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

Artisan::command('bot:monitor', function (App\Services\Alerts\BotMonitor $monitor) {
    foreach ($monitor->run() as $line) {
        $this->line($line);
    }
})->purpose('Check the bot and email the owner about problems (runs every minute)');

Artisan::command('bot:daily-summary', function (App\Services\Alerts\BotMonitor $monitor) {
    $this->line($monitor->dailySummary() ? 'sent' : 'not sent');
})->purpose('Email the owner a short daily report');

Artisan::command('bot:test-alert', function () {
    $to = App\Services\Alerts\BotMonitor::recipients();
    Illuminate\Support\Facades\Mail::raw("This is a test. If you can read this, bot alerts will reach you.\n\n-- ".config('app.name'),
        fn ($m) => $m->to($to)->subject('[BTC bot] Test alert'));
    $this->info('Test alert sent to '.implode(', ', $to));
})->purpose('Send a test email to the alert recipients');

Schedule::command('bot:monitor')->everyMinute()->withoutOverlapping();
Schedule::command('bot:daily-summary')->dailyAt(config('alerts.daily_summary_at'));

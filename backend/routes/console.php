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

Artisan::command('exchange:reencrypt', function (App\Services\Security\KeyVault $vault) {
    $moved = 0;
    foreach (App\Models\ExchangeConnection::all() as $c) {
        $stored = $c->getRawOriginal('private_key');
        if ($stored !== null && $vault->needsReencrypt($stored)) {
            $c->private_key = $c->private_key;   // decrypt the old way, encrypt the new way
            $c->save();
            $moved++;
        }
    }
    $this->info(($vault->usesKeyFile() ? 'Exchange keys use the separate key file. ' : 'No EXCHANGE_KEY_FILE set: exchange keys use the app key. ')
        ."Re-encrypted: {$moved}.");

    return 0;
})->purpose('Move stored exchange keys to the current encryption (separate key file when EXCHANGE_KEY_FILE is set)');

Artisan::command('account:check', function (App\Services\Coinbase\AccountCheck $check) {
    $r = $check->run();
    $this->line($r['status'].(isset($r['message']) ? ': '.$r['message'] : ''));

    return 0;
})->purpose('Read the real Coinbase futures account (View-only key) and compare it with the bot');

Artisan::command('bot:weekly-report {--print : show the report here instead of emailing it}', function (App\Services\Alerts\BotMonitor $monitor) {
    $text = $monitor->weeklyReport(! $this->option('print'));
    $this->line($text === null ? 'not sent (replay mode or email failed, see the log)' : ($this->option('print') ? $text : 'sent'));

    return $text === null ? 1 : 0;
})->purpose('Email the weekly practice-trading report (runs every Monday)');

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

Schedule::command('account:check')->everyMinute()->withoutOverlapping();
Schedule::command('bot:monitor')->everyMinute()->withoutOverlapping();
Schedule::command('bot:daily-summary')->dailyAt(config('alerts.daily_summary_at'));
Schedule::command('bot:weekly-report')->weeklyOn(1, config('alerts.daily_summary_at'));

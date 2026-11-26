<?php

namespace App\Services\Alerts;

use App\Models\BotAlert;
use App\Models\User;
use App\Services\Coinbase\AccountCheck;
use App\Services\EngineSource;
use App\Services\Reports\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Checks the paper engine once a minute and emails the owner when something needs attention:
 * the bot program stopped, market data was lost, the bot reports an error, or the daily loss limit
 * stopped it. Each problem is emailed once, and again when it clears.
 */
class BotMonitor
{
    public function __construct(private readonly EngineSource $engine) {}

    /** @return array<string, array{level: string, title: string, message: string, grace: bool}> */
    public function problems(): array
    {
        $state = $this->engine->state();
        if ($state === null || ! ($state['engine_online'] ?? false)) {
            return $this->accountProblems() + ['engine_offline' => [
                'level' => 'critical', 'grace' => true,
                'title' => 'The bot has stopped running',
                'message' => 'The bot program on the server is not running, so it is not watching the market. '
                    .'It normally restarts by itself within a minute; this alert means it has not. '
                    .'Any open practice trade is closed safely when it starts again.',
            ]];
        }

        $problems = $this->accountProblems();
        if (! ($state['connected'] ?? false)) {
            $problems['market_disconnected'] = [
                'level' => 'critical', 'grace' => true,
                'title' => 'The bot lost its connection to market prices',
                'message' => 'The bot cannot see live BTC prices, so it will not open new trades. '
                    .'It keeps reconnecting by itself.',
            ];
        }
        // "market data disconnected" is already covered by the alert above.
        $sameAsDisconnect = isset($problems['market_disconnected']) && ($state['error'] ?? null) === 'market data disconnected';
        if (($state['status'] ?? null) === 'error' && ! empty($state['error']) && ! $sameAsDisconnect) {
            $problems['bot_error'] = [
                'level' => 'critical', 'grace' => true,
                'title' => 'The bot reports a problem',
                'message' => 'The bot says: "'.$state['error'].'". It keeps retrying by itself.',
            ];
        }
        if ($state['settings_json']['daily_loss_limit_hit'] ?? false) {
            $limit = round(100 * (float) ($state['settings_json']['daily_loss_limit_pct'] ?? 0));
            $problems['daily_loss_limit'] = [
                'level' => 'warning', 'grace' => false,
                'title' => 'The bot stopped for today: daily loss limit reached',
                'message' => "Today's losses reached the daily limit ({$limit}% of the balance), so the bot stopped "
                    .'itself to protect the balance. It cannot be started again until 00:00 UTC (7 pm New York time).',
            ];
        }

        return $problems;
    }

    /** From the once-a-minute check of the real Coinbase account (AccountCheck). */
    private function accountProblems(): array
    {
        $check = AccountCheck::latest();
        if ($check === null) {
            return [];
        }
        if ($check['status'] === 'mismatch') {
            return ['account_mismatch' => [
                'level' => 'critical', 'grace' => true,
                'title' => 'Your Coinbase account does not match the bot',
                'message' => $check['message'],
            ]];
        }
        if ($check['status'] === 'failed' && ($check['failures'] ?? 0) >= 5) {
            return ['account_check_failed' => [
                'level' => 'warning', 'grace' => false,
                'title' => 'The bot cannot read your Coinbase account',
                'message' => 'For the last few minutes the bot could not check your Coinbase account: "'.$check['message'].'" '
                    .'If you deleted or changed the API key, connect a new View-only key in the app (Assets).',
            ]];
        }

        return [];
    }

    /** Opens, emails and resolves alerts. Returns what happened, for the command output. */
    public function run(): array
    {
        if (! $this->engine->acceptsCommands()) {
            return ['skipped: replay mode'];
        }
        $log = [];
        $problems = $this->problems();
        $open = BotAlert::whereNull('resolved_at')->get()->keyBy('key');

        foreach ($problems as $key => $p) {
            $alert = $open[$key] ?? BotAlert::create([
                'key' => $key, 'level' => $p['level'], 'title' => $p['title'], 'message' => $p['message'],
                'opened_at' => now(),
            ]);
            $alert->fill(['title' => $p['title'], 'message' => $p['message']]);
            $due = ! $p['grace'] || $alert->opened_at->diffInSeconds(now()) >= config('alerts.grace_seconds');
            if ($alert->notified_at === null && $due) {
                if ($this->send("⚠ {$p['title']}", $p['message'])) {
                    $alert->notified_at = now();
                    $log[] = "notified: {$key}";
                } else {
                    $log[] = "open: {$key} (email not sent, see the log; retrying next minute)";
                }
            } elseif ($alert->notified_at === null) {
                $log[] = "open: {$key} (waiting {$this->graceLeft($alert)} s before emailing)";
            } else {
                $log[] = "open: {$key} (already emailed)";
            }
            $alert->save();
        }

        foreach ($open as $key => $alert) {
            if (isset($problems[$key]) || ($key !== 'engine_offline' && isset($problems['engine_offline']))) {
                continue; // still happening (or cannot be checked while the bot is offline)
            }
            $alert->update(['resolved_at' => now()]);
            $log[] = "resolved: {$key}";
            if ($alert->notified_at !== null) {
                $minutes = max(1, (int) round($alert->opened_at->diffInMinutes(now())));
                $this->send("✓ Back to normal: {$alert->title}",
                    "This problem has cleared by itself after about {$minutes} minute(s). No action is needed.");
            }
        }

        return $log ?: ['all good'];
    }

    private function graceLeft(BotAlert $alert): int
    {
        return max(0, config('alerts.grace_seconds') - (int) $alert->opened_at->diffInSeconds(now()));
    }

    public function dailySummary(): bool
    {
        if (! $this->engine->acceptsCommands()) {
            return false;
        }
        $state = $this->engine->state() ?? [];
        $perf = $this->engine->performance(includeTest: false);
        $usd = fn ($v) => $v === null ? '–' : ($v < 0 ? '-' : '').'$'.number_format(abs((float) $v), 2);
        $status = match (true) {
            ! ($state['engine_online'] ?? false) => 'NOT RUNNING (please contact support)',
            (bool) ($state['running'] ?? false) => 'Running: watching the market and trading by itself',
            default => 'Stopped (press Start in the app to let it trade)',
        };
        $problems = BotAlert::whereNull('resolved_at')->pluck('title')->all();
        $lines = [
            'Daily report from your BTC bot (practice money, no real trades).',
            '',
            "Bot: {$status}",
            'Practice balance: '.$usd($state['balance_usd'] ?? null),
            'Result so far: '.$usd($perf['net_pnl_usd'] ?? 0).' after '.$usd($perf['total_fees_usd'] ?? 0).' in fees',
            'Trades so far: '.($perf['total_trades'] ?? 0).' ('.($perf['winning_trades'] ?? 0).' won, '.($perf['losing_trades'] ?? 0).' lost)',
            'Opportunities checked: '.number_format((int) ($perf['signals_evaluated'] ?? 0))
                .', good enough to trade: '.number_format((int) ($perf['signals_accepted'] ?? 0)),
            '',
            $problems ? 'Open problems: '.implode('; ', $problems) : 'No problems.',
            '',
            'Open the app for details.',
        ];

        return $this->send('Daily bot report', implode("\n", $lines));
    }

    /** @return list<string> */
    /** The weekly practice-period report (every Monday). Returns the text, or null in replay mode. */
    public function weeklyReport(bool $send = true): ?string
    {
        if (! $this->engine->acceptsCommands()) {
            return null;
        }
        $report = app(WeeklyReport::class);
        $text = $report->text($report->build(CarbonImmutable::now()->startOfDay()));
        if ($send && ! $this->send('Weekly bot report', $text)) {
            return null;
        }

        return $text;
    }

    public static function recipients(): array
    {
        return config('alerts.emails') ?: User::where('role', 'owner')->pluck('email')->all();
    }

    private function send(string $subject, string $body): bool
    {
        $to = self::recipients();
        if (! $to) {
            Log::warning("alert not sent (no recipients): {$subject}");

            return false;
        }
        try {
            Mail::raw($body."\n\n— ".config('app.name'), fn ($m) => $m->to($to)->subject('[BTC bot] '.$subject));

            return true;
        } catch (Throwable $e) {
            Log::error("alert email failed: {$subject}: {$e->getMessage()}");

            return false;
        }
    }
}

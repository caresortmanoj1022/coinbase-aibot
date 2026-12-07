<?php

namespace App\Services\Reports;

use App\Models\BotAlert;
use App\Services\Coinbase\AccountCheck;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The weekly report for the 2–4 week practice period (Milestone 2.8): what the bot did over the last
 * 7 days, in plain words, from the engine's own database. Real (non-TEST) trades only.
 */
class WeeklyReport
{
    /** Safety and other reasons a confident signal was not traded, in plain words (engine/btcopt/risk.py). */
    private const PAUSES = [
        'market_moving_fast' => 'BTC moving unusually fast',
        'order_already_active' => 'an earlier trade still settling',
        'cooldown' => 'short pause after a trade',
        'daily_trade_limit' => 'daily trade limit reached',
    ];

    public function build(CarbonImmutable $to, int $days = 7): array
    {
        $from = $to->subDays($days);
        [$a, $b] = [$from->getTimestampMs(), $to->getTimestampMs()];
        $db = DB::connection('engine');

        $trades = $db->table('paper_trades')->where('status', 'closed')->where('is_test', 0)
            ->whereBetween('exit_fill_ms', [$a, $b - 1])->get();
        $fees = $trades->sum(fn ($t) => (float) $t->entry_fee_usd + (float) $t->exit_fee_usd);
        $balanceStart = (float) $db->table('ledger')->where('ts_ms', '<', $a)->sum('amount_usd');
        // Money added during the week (the bot's first deposit) is part of the opening balance, not a gain.
        $balanceStart += (float) $db->table('ledger')->where('type', 'deposit')->whereBetween('ts_ms', [$a, $b - 1])->sum('amount_usd');
        $balanceEnd = (float) $db->table('ledger')->where('ts_ms', '<', $b)->sum('amount_usd');

        $signals = $db->table('signals')->whereBetween('ts_ms', [$a, $b - 1]);
        // Signals are logged about once a second while the bot runs, so distinct seconds ≈ time spent.
        $seconds = fn ($q) => (int) $q->selectRaw('COUNT(DISTINCT ts_ms / 1000) AS n')->value('n');
        $pauses = [];
        foreach (self::PAUSES as $reason => $words) {
            $s = $seconds((clone $signals)->where('reject_reason', $reason));
            if ($s > 0) {
                $pauses[$reason] = ['label' => $words, 'hours' => round($s / 3600, 1)];
            }
        }
        $rejectedEntries = $db->table('paper_trades')->where('status', 'rejected')->where('is_test', 0)
            ->whereBetween('signal_ms', [$a, $b - 1])->selectRaw('exit_reason, COUNT(*) AS n')->groupBy('exit_reason')
            ->pluck('n', 'exit_reason')->map(fn ($n) => (int) $n)->all();

        return [
            'from' => $from->toDateString(),
            'to' => $to->subSecond()->toDateString(),
            'trades' => $trades->count(),
            'won' => $trades->where('net_pnl_usd', '>', 0)->count(),
            'lost' => $trades->where('net_pnl_usd', '<=', 0)->count(),
            'net_usd' => round($trades->sum('net_pnl_usd'), 2),
            'fees_usd' => round($fees, 2),
            'best_trade_usd' => $trades->count() ? round($trades->max('net_pnl_usd'), 2) : null,
            'worst_trade_usd' => $trades->count() ? round($trades->min('net_pnl_usd'), 2) : null,
            'balance_start_usd' => round($balanceStart, 2),
            'balance_end_usd' => round($balanceEnd, 2),
            'hours_watching' => round($seconds(clone $signals) / 3600, 1),
            'opportunities' => (clone $signals)->count(),
            'confident_enough' => (clone $signals)->whereColumn('probability', '>=', 'threshold')->count(),
            'highest_confidence' => ($p = (clone $signals)->max('probability')) !== null ? (float) $p : null,
            'threshold' => ($t = (clone $signals)->orderByDesc('id')->value('threshold')) !== null ? (float) $t : null,
            'pauses' => $pauses,
            'refused_entries' => $rejectedEntries,
            'alerts' => BotAlert::whereBetween('opened_at', [$from, $to])->orderBy('opened_at')->pluck('title')->all(),
            'account_check' => AccountCheck::latest()['status'] ?? null,
        ];
    }

    public function text(array $r): string
    {
        $usd = fn (?float $v) => $v === null ? '–' : ($v < 0 ? '-' : '').'$'.number_format(abs($v), 2);
        $pct = fn (?float $v) => $v === null ? '–' : round(100 * $v, 1).'%';
        $change = $r['balance_end_usd'] - $r['balance_start_usd'];
        $lines = [
            "Weekly report from your BTC bot, {$r['from']} to {$r['to']} (practice money, no real trades).",
            '',
            'RESULT',
            'Trades: '.$r['trades'].($r['trades'] ? " ({$r['won']} won, {$r['lost']} lost)" : ''),
            'Result after fees: '.$usd($r['net_usd']).($r['trades'] ? ' (fees paid: '.$usd($r['fees_usd']).')' : ''),
        ];
        if ($r['trades']) {
            $lines[] = 'Best trade: '.$usd($r['best_trade_usd']).', worst trade: '.$usd($r['worst_trade_usd']);
        }
        $lines[] = 'Practice balance: '.$usd($r['balance_start_usd']).' -> '.$usd($r['balance_end_usd'])
            .' ('.($change >= 0 ? '+' : '-').$usd(abs($change)).')';
        $lines = array_merge($lines, [
            '',
            'WHAT THE BOT SAW',
            'Time watching the market: '.$r['hours_watching'].' hours',
            'Opportunities checked: '.number_format($r['opportunities']).', confident enough to trade: '.number_format($r['confident_enough']),
        ]);
        if ($r['highest_confidence'] !== null) {
            $lines[] = 'Highest confidence seen: '.$pct($r['highest_confidence']).' (it needs '.$pct($r['threshold']).' to trade)';
        }
        if ($r['pauses'] || $r['refused_entries']) {
            $lines[] = '';
            $lines[] = 'SAFETY PAUSES';
            foreach ($r['pauses'] as $p) {
                $lines[] = "- {$p['label']}: about {$p['hours']} hours";
            }
            foreach ($r['refused_entries'] as $reason => $n) {
                $lines[] = "- trade refused ({$reason}): {$n}";
            }
        }
        $lines[] = '';
        $lines[] = 'PROBLEMS';
        $lines[] = $r['alerts'] ? implode("\n", array_map(fn ($t) => "- {$t}", $r['alerts'])) : 'None this week.';
        $lines[] = 'Coinbase account check: '.match ($r['account_check']) {
            'ok' => 'matches the bot (no real positions or orders)',
            'mismatch' => 'DOES NOT MATCH, see the alert emails',
            'failed' => 'could not read the account',
            'not_connected' => 'Coinbase key not connected',
            default => 'not checked yet',
        };
        $lines[] = '';
        $lines[] = match (true) {
            $r['trades'] > 0 => 'Open the app for every trade in detail.',
            $r['opportunities'] === 0 => 'The bot did not run this week (it was stopped). Press Start in the app to let it trade.',
            default => 'No trades this week means the bot never found a chance it judged good enough after fees. That is the bot protecting the balance, not a fault.',
        };

        return implode("\n", $lines);
    }
}

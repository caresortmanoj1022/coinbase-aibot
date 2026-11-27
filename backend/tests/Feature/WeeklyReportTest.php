<?php

namespace Tests\Feature;

use App\Models\BotAlert;
use App\Services\EngineRepository;
use App\Services\EngineSource;
use App\Services\Reports\WeeklyReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WeeklyReportTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = tempnam(sys_get_temp_dir(), 'engine_');
        config(['database.connections.engine.database' => $this->path]);
        DB::purge('engine');
        DB::connection('engine')->unprepared(file_get_contents(base_path('../engine/btcopt/schema.sql')));
        $this->app->instance(EngineSource::class, new EngineRepository);
        $this->monday = CarbonImmutable::parse('2026-11-30 00:00:00', 'UTC');
    }

    protected function tearDown(): void
    {
        DB::disconnect('engine');
        @unlink($this->path);
        parent::tearDown();
    }

    private function ms(string $when): int
    {
        return CarbonImmutable::parse($when, 'UTC')->getTimestampMs();
    }

    private function trade(string $exit, float $net, float $fees, int $test = 0, string $status = 'closed', ?string $reason = null): void
    {
        DB::connection('engine')->table('paper_trades')->insert([
            'side' => 'CALL', 'instrument' => 'BIP-20DEC30-CDE', 'contracts' => 1, 'requested_contracts' => 1,
            'allocation_usd' => 1000, 'signal_ms' => $this->ms($exit) - 60_000, 'exit_fill_ms' => $status === 'closed' ? $this->ms($exit) : null,
            'entry_fee_usd' => $fees / 2, 'exit_fee_usd' => $fees / 2, 'net_pnl_usd' => $net, 'is_test' => $test,
            'status' => $status, 'exit_reason' => $reason,
        ]);
    }

    private function signal(string $when, float $p, ?string $reason): void
    {
        DB::connection('engine')->table('signals')->insert(['ts_ms' => $this->ms($when), 'side' => 'CALL', 'probability' => $p,
            'threshold' => 0.97, 'accepted' => $reason === null ? 1 : 0, 'reject_reason' => $reason, 'model_version' => 'perp-v1']);
    }

    public function test_the_week_is_summed_from_the_engine_database(): void
    {
        $db = DB::connection('engine');
        $db->table('ledger')->insert([
            ['ts_ms' => $this->ms('2026-11-01'), 'type' => 'deposit', 'amount_usd' => 10000],
            ['ts_ms' => $this->ms('2026-11-24 10:00'), 'type' => 'realised_pnl', 'amount_usd' => 5],
            ['ts_ms' => $this->ms('2026-11-24 10:00'), 'type' => 'fee', 'amount_usd' => -2.6],
            ['ts_ms' => $this->ms('2026-11-30 01:00'), 'type' => 'fee', 'amount_usd' => -1],   // next week
        ]);
        $this->trade('2026-11-24 10:00', 2.40, 2.60);
        $this->trade('2026-11-26 15:00', -3.10, 1.30);
        $this->trade('2026-11-26 16:00', -1.20, 1.30, test: 1);              // TEST: left out
        $this->trade('2026-11-20 09:00', 9.00, 1.30);                         // previous week: left out
        $this->trade('2026-11-25 12:00', 0, 0, status: 'rejected', reason: 'thin_market');
        $this->signal('2026-11-25 12:00:00', 0.41, 'below_threshold');
        $this->signal('2026-11-25 12:00:01', 0.98, 'market_moving_fast');
        $this->signal('2026-11-25 12:00:02', 0.98, 'market_moving_fast');
        $this->signal('2026-11-25 12:00:03', 0.985, null);
        BotAlert::create(['key' => 'engine_offline', 'level' => 'critical', 'title' => 'The bot has stopped running',
            'message' => 'x', 'opened_at' => '2026-11-27 08:00:00']);

        $r = app(WeeklyReport::class)->build($this->monday);

        $this->assertSame(['2026-11-23', '2026-11-29', 2, 1, 1, -0.7, 3.9], [$r['from'], $r['to'], $r['trades'], $r['won'], $r['lost'], $r['net_usd'], $r['fees_usd']]);
        $this->assertSame([10000.0, 10002.4], [$r['balance_start_usd'], $r['balance_end_usd']]);
        $this->assertSame([4, 3, 0.985, 0.97], [$r['opportunities'], $r['confident_enough'], $r['highest_confidence'], $r['threshold']]);
        $this->assertSame(['thin_market' => 1], $r['refused_entries']);
        $this->assertArrayHasKey('market_moving_fast', $r['pauses']);
        $this->assertSame(['The bot has stopped running'], $r['alerts']);

        $text = app(WeeklyReport::class)->text($r);
        $this->assertStringContainsString('Trades: 2 (1 won, 1 lost)', $text);
        $this->assertStringContainsString('Result after fees: -$0.70 (fees paid: $3.90)', $text);
        $this->assertStringContainsString('$10,000.00 -> $10,002.40 (+$2.40)', $text);
        $this->assertStringContainsString('BTC moving unusually fast', $text);
        $this->assertStringContainsString('- The bot has stopped running', $text);
    }

    public function test_a_stopped_or_quiet_week_explains_why_there_were_no_trades_and_the_command_prints_it(): void
    {
        DB::connection('engine')->table('ledger')->insert(['ts_ms' => 0, 'type' => 'deposit', 'amount_usd' => 10000]);
        $report = app(WeeklyReport::class);
        $this->assertStringContainsString('did not run this week', $report->text($report->build($this->monday)));

        $this->signal(now()->subDay()->toDateTimeString(), 0.41, 'below_threshold');
        $this->assertSame(0, Artisan::call('bot:weekly-report', ['--print' => true]));
        $out = Artisan::output();
        $this->assertStringContainsString('Trades: 0', $out);
        $this->assertStringContainsString('Highest confidence seen: 41%', $out);
        $this->assertStringContainsString('never found a chance it judged good enough after fees', $out);
    }

    public function test_the_first_week_counts_the_starting_deposit_as_the_opening_balance_not_a_gain(): void
    {
        DB::connection('engine')->table('ledger')->insert(['ts_ms' => $this->ms($this->monday->subDays(2)->toDateTimeString()),
            'type' => 'deposit', 'amount_usd' => 10000]);
        $report = app(WeeklyReport::class);
        $r = $report->build($this->monday);
        $this->assertSame(10000.0, $r['balance_start_usd']);
        $this->assertStringContainsString('$10,000.00 -> $10,000.00 (+$0.00)', $report->text($r));
    }
}

<?php

namespace App\Services\Coinbase;

use App\Models\ExchangeConnection;
use App\Services\EngineSource;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Milestone 3.3: once a minute, read the owner's real Coinbase futures account with the View-only key and
 * compare it with what the bot expects. Read-only: it never places, changes or cancels anything.
 *
 * Coinbase endpoints (Advanced Trade API, "view" permission, checked against docs.cdp.coinbase.com):
 *   GET /api/v3/brokerage/cfm/positions                          positions[]: product_id, side LONG|SHORT, number_of_contracts
 *   GET /api/v3/brokerage/orders/historical/batch?order_status=OPEN&product_type=FUTURE   orders[]: product_id, client_order_id
 *   GET /api/v3/brokerage/cfm/balance_summary                    balance_summary: futures_buying_power, total_usd_balance, ...
 *
 * In paper trading the bot places no real orders, so it expects no real BTC Perp position and no open
 * BTC Perp orders. Anything else is reported (it may be a trade the owner made by hand). With live
 * trading (Milestone 3.1) the expected position comes from the bot's own live position instead, and a
 * mismatch must stop new entries.
 */
class AccountCheck
{
    public const CACHE_KEY = 'account_check';

    /** Results older than this are ignored (the scheduler may have stopped). */
    public const MAX_AGE_SECONDS = 600;

    public function __construct(private readonly EngineSource $engine) {}

    public static function latest(): ?array
    {
        $r = Cache::get(self::CACHE_KEY);

        return $r && now()->timestamp - ($r['checked_at_ts'] ?? 0) <= self::MAX_AGE_SECONDS ? $r : null;
    }

    public function run(): array
    {
        $previous = Cache::get(self::CACHE_KEY) ?? [];
        $connection = ExchangeConnection::coinbase();
        if ($connection === null) {
            return $this->save(['status' => 'not_connected', 'failures' => 0]);
        }
        $product = config('coinbase.perp_product_id');

        try {
            $client = new CoinbaseClient(new CoinbaseJwt($connection->key_name, $connection->private_key), config('coinbase.base_url'));
            $positions = $client->get('/api/v3/brokerage/cfm/positions')['positions'] ?? [];
            $orders = $client->get('/api/v3/brokerage/orders/historical/batch?order_status=OPEN&product_type=FUTURE')['orders'] ?? [];
            $balance = $client->get('/api/v3/brokerage/cfm/balance_summary')['balance_summary'] ?? [];
        } catch (Throwable $e) {
            return $this->save([
                'status' => 'failed',
                'message' => $e instanceof CoinbaseException ? $e->getMessage() : 'Could not read the Coinbase account.',
                'failures' => ($previous['failures'] ?? 0) + 1,
            ]);
        }

        $real = 0.0;
        foreach ($positions as $p) {
            if (($p['product_id'] ?? null) === $product) {
                $n = (float) ($p['number_of_contracts'] ?? 0);
                $real += ($p['side'] ?? '') === 'SHORT' ? -$n : $n;
            }
        }
        $openOrders = count(array_filter($orders, fn ($o) => ($o['product_id'] ?? null) === $product));
        $expected = $this->expectedContracts();

        $result = [
            'product_id' => $product,
            'real_contracts' => $real,          // + long, - short
            'expected_contracts' => $expected,
            'open_orders' => $openOrders,
            'futures_buying_power_usd' => self::amount($balance['futures_buying_power'] ?? null),
            'total_usd_balance' => self::amount($balance['total_usd_balance'] ?? null),
            'failures' => 0,
        ];
        $mismatch = abs($real - $expected) > 1e-9 || $openOrders > 0;
        $result['status'] = $mismatch ? 'mismatch' : 'ok';
        $result['message'] = $mismatch ? $this->describe($real, $expected, $openOrders) : 'Matches what the bot expects.';

        return $this->save($result);
    }

    /** Contracts the bot believes it holds on the real exchange: always 0 while it paper trades. */
    private function expectedContracts(): float
    {
        $state = $this->engine->state() ?? [];
        if (($state['mode'] ?? 'paper') === 'paper') {
            return 0.0;
        }
        $p = $state['position_json'] ?? null;

        return $p ? (($p['side'] ?? 'CALL') === 'PUT' ? -1 : 1) * (float) ($p['contracts'] ?? 0) : 0.0;
    }

    private function describe(float $real, float $expected, int $orders): string
    {
        $fmt = fn (float $c) => $c == 0 ? 'no position' : ($c > 0 ? 'LONG ' : 'SHORT ').rtrim(rtrim(number_format(abs($c), 4, '.', ''), '0'), '.').' contract(s)';
        $parts = [];
        if (abs($real - $expected) > 1e-9) {
            $parts[] = 'Your Coinbase account shows '.$fmt($real).' in BTC Perp, but the bot expects '.$fmt($expected).'.';
        }
        if ($orders > 0) {
            $parts[] = "There are {$orders} open BTC Perp order(s) on your Coinbase account.";
        }
        $parts[] = $expected == 0 && ($this->engine->state()['mode'] ?? 'paper') === 'paper'
            ? 'The bot trades with practice money only, so it did not place these and is not managing them. If you did not place them yourself, check your Coinbase account.'
            : 'The bot will not open new trades until this is resolved.';

        return implode(' ', $parts);
    }

    private static function amount(mixed $a): ?float
    {
        return is_array($a) && isset($a['value']) ? (float) $a['value'] : null;
    }

    private function save(array $result): array
    {
        $result['checked_at'] = now()->toIso8601String();
        $result['checked_at_ts'] = now()->timestamp;
        Cache::forever(self::CACHE_KEY, $result);

        return $result;
    }
}

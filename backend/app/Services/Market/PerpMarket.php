<?php

namespace App\Services\Market;

use App\Models\ExchangeConnection;
use App\Services\Coinbase\CoinbaseException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Live snapshot of the Coinbase US BTC perpetual-style future from Coinbase's public market data
 * (no key): GET /api/v3/brokerage/market/products/{id} and /market/product_book.
 */
class PerpMarket
{
    public function snapshot(): array
    {
        return Cache::remember('market.perp', 3, fn () => $this->fetch());
    }

    /** Uncached snapshot, for trade entry and exit prices. */
    public function fresh(): array
    {
        $snap = $this->fetch();
        Cache::put('market.perp', $snap, 3);

        return $snap;
    }

    private function fetch(): array
    {
        $id = config('coinbase.perp_product_id');
        $base = rtrim(config('coinbase.base_url'), '/').'/api/v3/brokerage/market';
        try {
            // Product details (contract size, funding, volume) change slowly: cached for 30 s so a trade's
            // entry / exit only waits for the order book.
            $p = Cache::get('market.perp.product');
            if ($p === null) {
                $product = Http::acceptJson()->timeout(8)->get("$base/products/$id");
                if ($product->failed()) {
                    throw new CoinbaseException('Coinbase market data is not available right now.');
                }
                $p = $product->json();
                Cache::put('market.perp.product', $p, 30);
            }
            $book = Http::acceptJson()->timeout(8)->get("$base/product_book", ['product_id' => $id, 'limit' => 1]);
        } catch (ConnectionException) {
            throw new CoinbaseException('Could not reach Coinbase market data. Try again in a moment.');
        }
        if ($book->failed()) {
            throw new CoinbaseException('Coinbase market data is not available right now.');
        }

        $details = $p['future_product_details'] ?? [];
        $bid = (float) ($book->json('pricebook.bids.0.price') ?? 0);
        $ask = (float) ($book->json('pricebook.asks.0.price') ?? 0);
        $mid = $bid > 0 && $ask > 0 ? ($bid + $ask) / 2 : (float) ($p['mid_market_price'] ?? $p['price'] ?? 0);
        $contract = (float) ($details['contract_size'] ?? 0);
        [$fee, $feeSource] = $this->takerFee();
        $spread = $bid > 0 && $ask > 0 ? ($ask - $bid) / $mid : null;

        return [
            'product_id' => $id,
            'name' => $p['display_name'] ?? $id,
            'venue' => strtoupper((string) ($details['venue'] ?? '')),
            'price' => (float) ($p['price'] ?? $mid),
            'bid' => $bid ?: null,
            'ask' => $ask ?: null,
            'bid_size' => (float) ($book->json('pricebook.bids.0.size') ?? 0),
            'ask_size' => (float) ($book->json('pricebook.asks.0.size') ?? 0),
            'spread_pct' => $spread,
            'contract_size_btc' => $contract,
            'contract_notional_usd' => $contract * $mid,
            'min_contracts' => (float) ($p['base_min_size'] ?? 1),
            'fee_per_side' => $fee,
            'fee_source' => $feeSource,
            'round_trip_cost_pct' => $spread === null ? null : $spread + 2 * $fee,
            'funding_rate' => isset($details['funding_rate']) && $details['funding_rate'] !== '' ? (float) $details['funding_rate'] : null,
            'funding_interval' => $details['funding_interval'] ?? null,
            'open_interest' => isset($details['open_interest']) ? (float) $details['open_interest'] : null,
            'volume_24h' => isset($p['volume_24h']) ? (float) $p['volume_24h'] : null,
            'index_price' => isset($details['index_price']) ? (float) $details['index_price'] : null,
            'trading_disabled' => (bool) ($p['trading_disabled'] ?? false),
            'as_of' => $book->json('pricebook.time') ?? now()->toIso8601String(),
        ];
    }

    /** The connected account's real taker fee if known, else the documented default. */
    private function takerFee(): array
    {
        $rate = ExchangeConnection::coinbase()?->fee_tier['taker_fee_rate'] ?? null;

        return $rate !== null && $rate !== ''
            ? [(float) $rate, 'your Coinbase account']
            : [(float) config('coinbase.default_futures_fee'), 'Coinbase futures guide (0.05%, to confirm with your account)'];
    }
}

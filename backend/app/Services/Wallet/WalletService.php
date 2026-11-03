<?php

namespace App\Services\Wallet;

use App\Services\Coinbase\CoinbaseClient;
use App\Services\Coinbase\CoinbaseException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;

/**
 * The account owner's own Coinbase wallet, read-only: balances, existing deposit addresses
 * and transaction history. The app never creates addresses and never moves funds, and it
 * never shows an address that did not come from Coinbase.
 */
class WalletService
{
    public function __construct(private readonly ?CoinbaseClient $client) {}

    public function connected(): bool
    {
        return $this->client !== null;
    }

    /** @return list<array{id: string, code: string, name: string, balance: string, primary: bool}> */
    public function accounts(): array
    {
        $this->requireClient();
        $core = config('coinbase.core_assets');

        return Cache::remember('coinbase.accounts', config('coinbase.cache_seconds'), function () use ($core) {
            return collect($this->client->getAll('/v2/accounts'))
                ->filter(fn ($a) => ($a['type'] ?? 'wallet') === 'wallet')
                ->map(fn ($a) => [
                    'id' => (string) $a['id'],
                    'code' => (string) ($a['currency']['code'] ?? $a['balance']['currency'] ?? ''),
                    'name' => (string) ($a['currency']['name'] ?? $a['name'] ?? ''),
                    'balance' => (string) ($a['balance']['amount'] ?? '0'),
                    'primary' => (bool) ($a['primary'] ?? false),
                ])
                ->filter(fn ($a) => (float) $a['balance'] > 0 || in_array($a['code'], $core, true))
                // Core assets first in their configured order, then the rest by amount held.
                ->sortBy(fn ($a) => [
                    in_array($a['code'], $core, true) ? array_search($a['code'], $core, true) : count($core),
                    -(float) $a['balance'],
                ])
                ->values()
                ->all();
        });
    }

    public function addresses(string $accountId): array
    {
        $this->ownAccount($accountId);

        $rows = Cache::remember("coinbase.addresses.$accountId", 300, fn () => $this->client->getAll("/v2/accounts/$accountId/addresses", 2));

        return collect($rows)
            ->filter(fn ($a) => is_string($a['address'] ?? null) && $a['address'] !== '')
            ->map(fn ($a) => [
                'address' => $a['address'],
                'network' => $a['network'] ?? null,
                'name' => $a['name'] ?? null,
                'created_at' => $a['created_at'] ?? null,
                'qr' => $this->qrDataUri($a['address']),
            ])
            ->values()
            ->all();
    }

    public function transactions(string $accountId): array
    {
        $this->ownAccount($accountId);

        $rows = Cache::remember("coinbase.transactions.$accountId", config('coinbase.cache_seconds'),
            fn () => $this->client->getAll("/v2/accounts/$accountId/transactions", 2));

        return collect($rows)->map(fn ($t) => [
            'id' => $t['id'] ?? null,
            'type' => $t['type'] ?? null,
            'status' => $t['status'] ?? null,
            'amount' => $t['amount']['amount'] ?? null,
            'currency' => $t['amount']['currency'] ?? null,
            'native_amount' => $t['native_amount']['amount'] ?? null,
            'native_currency' => $t['native_amount']['currency'] ?? null,
            'created_at' => $t['created_at'] ?? null,
            'network' => $t['network']['network_name'] ?? null,
            'hash' => $t['network']['hash'] ?? null,
            'address' => $t['to']['address'] ?? $t['from']['address'] ?? null,
        ])->values()->all();
    }

    /** Only accounts Coinbase listed for this key may be queried. */
    private function ownAccount(string $accountId): array
    {
        $this->requireClient();
        $account = collect($this->accounts())->firstWhere('id', $accountId);
        if ($account === null) {
            throw new CoinbaseException('That wallet was not found in your Coinbase account.');
        }

        return $account;
    }

    private function requireClient(): void
    {
        if ($this->client === null) {
            throw new CoinbaseException('No Coinbase account is connected.');
        }
    }

    private function qrDataUri(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}

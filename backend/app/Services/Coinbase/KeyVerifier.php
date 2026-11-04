<?php

namespace App\Services\Coinbase;

use Throwable;

/**
 * Checks a CDP API key against Coinbase before it is stored:
 * GET /api/v3/brokerage/key_permissions must report View, and (for this stage) no Trade or Transfer.
 */
class KeyVerifier
{
    private const KEY_NAME = '#^organizations/[A-Za-z0-9-]+/apiKeys/[A-Za-z0-9-]+$#';

    public function __construct(private readonly string $baseUrl) {}

    /** Turns pasted text (with real or "\n" line breaks) into a PEM block. */
    public static function normalisePem(string $pem): string
    {
        return trim(str_replace(['\n', "\r\n"], "\n", trim($pem)))."\n";
    }

    /** @return array{permissions: array, fee_tier: ?array} */
    public function verify(string $keyName, string $pem): array
    {
        if (! preg_match(self::KEY_NAME, $keyName)) {
            throw new CoinbaseException('The API key name should look like organizations/…/apiKeys/…. Copy it from the Coinbase window exactly.');
        }
        if (! str_starts_with($pem, '-----BEGIN EC PRIVATE KEY-----')) {
            throw new CoinbaseException('The private key must be an ECDSA key (it starts with -----BEGIN EC PRIVATE KEY-----). Create the key again with the signature algorithm set to ECDSA.');
        }

        $client = new CoinbaseClient(new CoinbaseJwt($keyName, $pem), $this->baseUrl);
        try {
            $permissions = $client->get('/api/v3/brokerage/key_permissions');
        } catch (CoinbaseException $e) {
            throw $e;
        } catch (Throwable) {
            throw new CoinbaseException('The private key could not be read. Paste the whole key, including the BEGIN and END lines.');
        }

        if (! ($permissions['can_view'] ?? false)) {
            throw new CoinbaseException('This key cannot view your account. Create a key with the View permission.');
        }
        if (($permissions['can_trade'] ?? false) || ($permissions['can_transfer'] ?? false)) {
            throw new CoinbaseException('For now the key must be View only, but this key can also trade or move funds. Delete it in Coinbase and create a new key with only View ticked.');
        }

        try {
            $summary = $client->get('/api/v3/brokerage/transaction_summary?product_type=FUTURE');
            $feeTier = isset($summary['fee_tier']) ? [
                'pricing_tier' => $summary['fee_tier']['pricing_tier'] ?? null,
                'taker_fee_rate' => $summary['fee_tier']['taker_fee_rate'] ?? null,
                'maker_fee_rate' => $summary['fee_tier']['maker_fee_rate'] ?? null,
            ] : null;
        } catch (CoinbaseException) {
            $feeTier = null; // optional: the connection still works without it
        }

        return [
            'permissions' => [
                'can_view' => true,
                'can_trade' => false,
                'can_transfer' => false,
                'portfolio_uuid' => $permissions['portfolio_uuid'] ?? null,
                'portfolio_type' => $permissions['portfolio_type'] ?? null,
            ],
            'fee_tier' => $feeTier,
        ];
    }
}

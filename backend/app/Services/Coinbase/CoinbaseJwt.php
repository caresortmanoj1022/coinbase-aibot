<?php

namespace App\Services\Coinbase;

use Firebase\JWT\JWT;

/**
 * Builds the per-request JWT for a CDP API key, as documented in
 * https://docs.cdp.coinbase.com/coinbase-app/authentication-authorization/api-key-authentication
 * (ES256, iss "cdp", sub/kid = key name, a random nonce, valid for 2 minutes, one token per request).
 */
class CoinbaseJwt
{
    public function __construct(private readonly string $keyName, private readonly string $privateKeyPem) {}

    public static function fromConfig(): self
    {
        return new self(
            (string) config('coinbase.key_name'),
            str_replace('\n', "\n", (string) config('coinbase.private_key')),
        );
    }

    /** @param string $uri "METHOD host/path", e.g. "GET api.coinbase.com/v2/accounts" */
    public function forRequest(string $uri): string
    {
        $now = time();

        return JWT::encode(
            ['sub' => $this->keyName, 'iss' => 'cdp', 'nbf' => $now, 'exp' => $now + 120, 'uri' => $uri],
            $this->privateKeyPem,
            'ES256',
            $this->keyName,
            ['nonce' => bin2hex(random_bytes(16))],
        );
    }
}

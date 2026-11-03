<?php

namespace App\Services\Coinbase;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Read-only client for the Coinbase App API (v2). It only ever sends GET requests.
 */
class CoinbaseClient
{
    private readonly string $host;

    public function __construct(private readonly CoinbaseJwt $jwt, private readonly string $baseUrl)
    {
        $port = parse_url($baseUrl, PHP_URL_PORT);
        $this->host = parse_url($baseUrl, PHP_URL_HOST).($port ? ":$port" : '');
    }

    /** @param string $pathWithQuery e.g. "/v2/accounts" or a pagination next_uri */
    public function get(string $pathWithQuery): array
    {
        $path = (string) parse_url($pathWithQuery, PHP_URL_PATH);
        // The documented uri claim is "METHOD host/path"; the query string is left out.
        $token = $this->jwt->forRequest('GET '.$this->host.$path);

        try {
            $res = Http::withToken($token)->acceptJson()->timeout(10)->get(rtrim($this->baseUrl, '/').$pathWithQuery);
        } catch (ConnectionException) {
            throw new CoinbaseException('Could not reach Coinbase. Try again in a moment.');
        }

        if (in_array($res->status(), [401, 403], true)) {
            throw new CoinbaseException('Coinbase did not accept the API key. Check that it is active and has the View permission.');
        }
        if ($res->status() === 429) {
            throw new CoinbaseException('Coinbase is limiting requests. Try again in a minute.');
        }
        if ($res->failed()) {
            throw new CoinbaseException("Coinbase returned an error ({$res->status()}).");
        }

        return $res->json() ?? [];
    }

    /** Follows pagination.next_uri, up to $maxPages pages. */
    public function getAll(string $path, int $maxPages = 5): array
    {
        $rows = [];
        for ($page = 0; $path && $page < $maxPages; $page++) {
            $body = $this->get($path);
            array_push($rows, ...($body['data'] ?? []));
            $path = $body['pagination']['next_uri'] ?? null;
        }

        return $rows;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\ExchangeConnection;
use Illuminate\Console\Command;

/**
 * Exports the decrypted Coinbase API key to stdout as JSON.
 *
 * Run by `btc-bot enable-live` on the server to write the key into the engine .env.
 * This command must be run as root or the btc-bot service user; it requires the
 * EXCHANGE_KEY_FILE to be present (set up by infra/vps/install.sh).
 *
 * Output: {"key_name": "organizations/.../apiKeys/...", "private_key": "-----BEGIN EC ..."}
 * Exit 1 if no Coinbase connection is stored or the key cannot be decrypted.
 */
class CoinbaseExportKey extends Command
{
    protected $signature = 'coinbase:export-key';

    protected $description = 'Write the decrypted Coinbase API key to stdout (used by btc-bot enable-live)';

    public function handle(): int
    {
        $conn = ExchangeConnection::coinbase();

        if ($conn === null) {
            $this->error('No Coinbase API key is stored. Connect the key in the app first.');

            return 1;
        }

        try {
            // Accessing $conn->private_key triggers the VaultEncrypted cast, which decrypts
            // using EXCHANGE_KEY_FILE. If the file is missing or the key is wrong, it throws.
            $privateKey = $conn->private_key;
        } catch (\Throwable $e) {
            $this->error('Failed to decrypt the Coinbase private key: '.$e->getMessage());

            return 1;
        }

        // Check that the stored key has at least trade scope.
        $perms = $conn->permissions ?? [];
        if (! in_array('trade', $perms, true)) {
            $this->error('The stored Coinbase key does not have trade permission. '
                .'Create a new View+Trade key in the app before enabling live mode.');

            return 1;
        }

        $this->line(json_encode([
            'key_name'    => $conn->key_name,
            'private_key' => $privateKey,
        ], JSON_UNESCAPED_SLASHES));

        return 0;
    }
}

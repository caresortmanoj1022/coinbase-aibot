<?php

namespace App\Services\Security;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Encrypts exchange API keys with their own key-encryption key, kept in a separate file outside the
 * database and outside the .env file (EXCHANGE_KEY_FILE, set up by infra/vps/install.sh).
 *
 * Why: the database and the .env are both in the nightly backups. With the key in its own file, which is
 * not backed up, a copied backup (or a leaked database plus .env) cannot reveal the Coinbase key. If the
 * file is ever lost, nothing is at risk: the owner reconnects the Coinbase key in the app.
 *
 * Without EXCHANGE_KEY_FILE (local development, the cPanel test server) values are encrypted with the
 * app key as before. Values carry a prefix, so both kinds can be read and old ones are moved over by
 * "php artisan exchange:reencrypt".
 */
class KeyVault
{
    public const PREFIX = 'kv1:';

    private ?Encrypter $encrypter = null;

    public function __construct(private readonly ?string $keyFile) {}

    public function usesKeyFile(): bool
    {
        return $this->keyFile !== null && $this->keyFile !== '';
    }

    public function encrypt(string $plain): string
    {
        return $this->usesKeyFile()
            ? self::PREFIX.$this->encrypter()->encryptString($plain)
            : Crypt::encryptString($plain);
    }

    public function decrypt(string $stored): string
    {
        return str_starts_with($stored, self::PREFIX)
            ? $this->encrypter()->decryptString(substr($stored, strlen(self::PREFIX)))
            : Crypt::decryptString($stored);
    }

    /** True if the stored value is not yet encrypted the way new values are. */
    public function needsReencrypt(string $stored): bool
    {
        return $this->usesKeyFile() !== str_starts_with($stored, self::PREFIX);
    }

    public static function newKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }
        if (! $this->usesKeyFile()) {
            throw new RuntimeException('This exchange key was encrypted with a key file, but EXCHANGE_KEY_FILE is not set. Reconnect the Coinbase key.');
        }
        $raw = is_readable($this->keyFile) ? trim((string) file_get_contents($this->keyFile)) : '';
        $key = base64_decode($raw, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException("The exchange key file {$this->keyFile} is missing or not valid. Reconnect the Coinbase key after restoring it.");
        }

        return $this->encrypter = new Encrypter($key, 'aes-256-gcm');
    }
}

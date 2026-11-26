<?php

namespace App\Models;

use App\Casts\VaultEncrypted;
use Illuminate\Database\Eloquent\Model;

/**
 * An exchange API key the account owner connected. The private key is encrypted (on the cloud server
 * with its own key file, see KeyVault) and is never returned by the API.
 */
class ExchangeConnection extends Model
{
    public const VENUE_COINBASE = 'coinbase';

    protected $fillable = ['user_id', 'venue', 'key_name', 'private_key', 'permissions', 'fee_tier', 'verified_at'];

    protected $hidden = ['private_key'];

    protected function casts(): array
    {
        return [
            'private_key' => VaultEncrypted::class,
            'permissions' => 'array',
            'fee_tier' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public static function coinbase(): ?self
    {
        return static::where('venue', self::VENUE_COINBASE)->latest('id')->first();
    }

    /** "organizations/…/apiKeys/abcd1234…" shown as "…/apiKeys/…1234". */
    public function maskedKeyName(): string
    {
        $id = (string) str($this->key_name)->afterLast('/');

        return '…/apiKeys/…'.substr($id, -4);
    }
}

<?php

namespace App\Casts;

use App\Services\Security\KeyVault;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** Stores an attribute encrypted by the KeyVault (separate key file on the server). */
class VaultEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(KeyVault::class)->decrypt($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(KeyVault::class)->encrypt((string) $value);
    }
}

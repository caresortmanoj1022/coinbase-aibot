<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'data', 'ip'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public static function record(Request $request, string $action, array $data = []): void
    {
        static::create([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'data' => $data,
            'ip' => $request->ip(),
        ]);
    }
}

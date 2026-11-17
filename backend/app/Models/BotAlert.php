<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A problem the monitor found with the bot, from when it was first seen until it cleared. */
class BotAlert extends Model
{
    protected $fillable = ['key', 'level', 'title', 'message', 'opened_at', 'notified_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'notified_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'level' => $this->level,
            'title' => $this->title,
            'message' => $this->message,
            'opened_at' => $this->opened_at->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
        ];
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40);                         // engine_offline, market_disconnected, bot_error, daily_loss_limit
            $table->string('level', 10);                       // critical | warning
            $table->string('title');
            $table->text('message');
            $table->timestamp('opened_at');
            $table->timestamp('notified_at')->nullable();      // email sent (after the grace period)
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['key', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_alerts');
    }
};

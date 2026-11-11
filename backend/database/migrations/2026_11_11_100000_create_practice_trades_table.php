<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('practice_trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('side', 4);                       // CALL = long (BTC up), PUT = short (BTC down)
            $table->string('product_id', 40);
            $table->decimal('amount_usd', 14, 2);
            $table->unsignedInteger('hold_seconds');
            $table->double('entry_price');                   // CALL buys at the ask, PUT sells at the bid
            $table->double('entry_mid');
            $table->unsignedBigInteger('entry_at_ms');
            $table->unsignedBigInteger('exit_due_ms');
            $table->double('exit_price')->nullable();        // CALL sells at the bid, PUT buys back at the ask
            $table->double('exit_mid')->nullable();
            $table->unsignedBigInteger('exit_at_ms')->nullable();
            $table->double('fee_per_side');
            $table->decimal('gross_pnl_usd', 14, 4)->nullable();
            $table->decimal('fees_usd', 14, 4)->nullable();
            $table->decimal('net_pnl_usd', 14, 4)->nullable();
            $table->decimal('balance_before_usd', 14, 2);
            $table->decimal('balance_after_usd', 14, 2)->nullable();
            $table->string('status', 10)->default('open');   // open | closed
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_trades');
    }
};

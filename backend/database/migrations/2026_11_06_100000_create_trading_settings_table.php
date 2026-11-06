<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('confidence_threshold', 5, 4)->default(0.97);
            $table->decimal('allocation_pct', 5, 4)->default(0.10);
            $table->decimal('stop_loss_pct', 5, 4)->default(0.03);
            $table->unsignedInteger('max_hold_seconds')->default(15);
            $table->decimal('daily_loss_limit_pct', 5, 4)->default(0.05);
            $table->string('instrument', 32)->default('btc_options');
            $table->string('order_type', 16)->default('market');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_settings');
    }
};

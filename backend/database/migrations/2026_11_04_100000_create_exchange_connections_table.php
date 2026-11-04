<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('venue', 32);
            $table->string('key_name', 255);
            $table->text('private_key');          // encrypted at rest (Eloquent "encrypted" cast)
            $table->json('permissions');          // as reported by Coinbase when the key was checked
            $table->json('fee_tier')->nullable();
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['user_id', 'venue']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_connections');
    }
};

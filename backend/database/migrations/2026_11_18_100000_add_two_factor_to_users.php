<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();            // encrypted with the app key
            $table->timestamp('two_factor_confirmed_at')->nullable();  // null = not switched on
            $table->text('two_factor_recovery_codes')->nullable();     // SHA-256 hashes, each usable once
            $table->unsignedBigInteger('two_factor_last_step')->nullable(); // stops a code being used twice
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_step']);
        });
    }
};

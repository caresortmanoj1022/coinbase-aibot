<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * BTC Perp becomes the default instrument: BTC options are not offered to US retail customers, so the
 * client can only trade BTC Perp. Settings rows the owner never edited follow the new default; a choice
 * the owner made is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('trading_settings')->whereNull('updated_by')->where('instrument', 'btc_options')
            ->update(['instrument' => 'btc_perp']);
    }

    public function down(): void
    {
        DB::table('trading_settings')->whereNull('updated_by')->where('instrument', 'btc_perp')
            ->update(['instrument' => 'btc_options']);
    }
};

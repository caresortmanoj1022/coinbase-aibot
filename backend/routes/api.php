<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BotController;
use App\Http\Controllers\Api\CoinbaseConnectionController;
use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Api\PracticeController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StudyController;
use App\Http\Controllers\Api\TradeController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/health', [AlertController::class, 'health'])->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::get('/auth/two-factor', [AuthController::class, 'twoFactorStatus']);
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('/auth/password', [AuthController::class, 'changePassword']);
            Route::post('/auth/two-factor/setup', [AuthController::class, 'twoFactorSetup']);
            Route::post('/auth/two-factor/confirm', [AuthController::class, 'twoFactorConfirm']);
            Route::post('/auth/two-factor/disable', [AuthController::class, 'twoFactorDisable']);
            Route::post('/auth/two-factor/recovery-codes', [AuthController::class, 'twoFactorRecoveryCodes']);
        });

        Route::get('/dashboard', [BotController::class, 'dashboard']);
        Route::get('/alerts', [AlertController::class, 'index']);
        Route::get('/bot', [BotController::class, 'show']);
        Route::post('/bot/{command}', [BotController::class, 'command'])
            ->whereIn('command', ['start', 'stop', 'emergency-stop', 'test-trade']);
        Route::get('/bot/commands/{id}', [BotController::class, 'commandStatus'])->whereNumber('id');
        Route::get('/positions/active', [BotController::class, 'activePosition']);
        Route::get('/market/history', [BotController::class, 'marketHistory']);

        Route::get('/studies/holding-time', [StudyController::class, 'holdingTime']);
        Route::get('/studies/perp', [MarketController::class, 'perpStudy']);
        Route::get('/studies/ai-model', [StudyController::class, 'aiModel']);
        Route::get('/studies/btc-moves', [StudyController::class, 'btcMoves']);

        Route::get('/settings', [SettingsController::class, 'show']);
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('throttle:10,1');
        Route::get('/market/perp', [MarketController::class, 'perp']);

        Route::get('/practice', [PracticeController::class, 'index']);
        Route::post('/practice/trades', [PracticeController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/practice/trades/{id}', [PracticeController::class, 'show'])->whereNumber('id');
        Route::post('/practice/reset', [PracticeController::class, 'reset'])->middleware('throttle:5,1');

        Route::get('/coinbase/connection', [CoinbaseConnectionController::class, 'show']);
        Route::get('/coinbase/account-check', [CoinbaseConnectionController::class, 'accountCheck']);
        Route::post('/coinbase/connection', [CoinbaseConnectionController::class, 'store'])->middleware('throttle:5,1');
        Route::delete('/coinbase/connection', [CoinbaseConnectionController::class, 'destroy']);

        Route::get('/wallet', [WalletController::class, 'show']);
        Route::get('/wallet/{account}/addresses', [WalletController::class, 'addresses'])->where('account', '[A-Za-z0-9-]{1,64}');
        Route::get('/wallet/{account}/transactions', [WalletController::class, 'transactions'])->where('account', '[A-Za-z0-9-]{1,64}');

        Route::get('/trades', [TradeController::class, 'index']);
        Route::get('/trades/{id}', [TradeController::class, 'show'])->whereNumber('id');
        Route::get('/performance', [TradeController::class, 'performance']);
    });
});

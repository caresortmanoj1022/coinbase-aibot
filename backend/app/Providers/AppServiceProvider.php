<?php

namespace App\Providers;

use App\Services\Coinbase\CoinbaseClient;
use App\Services\Coinbase\CoinbaseJwt;
use App\Services\EngineRepository;
use App\Services\Wallet\WalletService;
use App\Services\EngineSource;
use App\Services\ReplayEngineSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EngineSource::class, fn () => config('engine.mode') === 'replay'
            ? new ReplayEngineSource(config('engine.replay_file'))
            : new EngineRepository);

        // Without a configured key the wallet reports "not connected"; it never shows sample data.
        $this->app->singleton(WalletService::class, fn () => new WalletService(
            config('coinbase.key_name') && config('coinbase.private_key')
                ? new CoinbaseClient(CoinbaseJwt::fromConfig(), config('coinbase.base_url'))
                : null,
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        // The app polls the dashboard and active position about once per second.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
    }
}

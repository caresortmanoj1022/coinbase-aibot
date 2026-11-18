<?php

namespace App\Providers;

use App\Models\ExchangeConnection;
use App\Services\Coinbase\CoinbaseClient;
use App\Services\Coinbase\CoinbaseJwt;
use App\Services\Coinbase\KeyVerifier;
use App\Services\Security\KeyVault;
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

        // The owner's connected key first, then a key from .env; without either the wallet reports
        // "not connected" and never shows sample data.
        $this->app->singleton(WalletService::class, function () {
            $connection = ExchangeConnection::coinbase();
            if ($connection !== null) {
                $jwt = new CoinbaseJwt($connection->key_name, $connection->private_key);
            } elseif (config('coinbase.key_name') && config('coinbase.private_key')) {
                $jwt = CoinbaseJwt::fromConfig();
            } else {
                return new WalletService(null);
            }

            return new WalletService(new CoinbaseClient($jwt, config('coinbase.base_url')));
        });

        $this->app->singleton(KeyVault::class, fn () => new KeyVault(config('coinbase.key_file')));

        $this->app->bind(KeyVerifier::class, fn () => new KeyVerifier(config('coinbase.base_url')));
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

<?php

namespace Jgroup\BankID;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\RpApi\RpApi;
use Jgroup\BankID\Service\BankIDService;
use Jgroup\BankID\Service\SessionTransactionStore;
use Jgroup\BankID\Service\TransactionStore;

class BankIDServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/config.php' => config_path('bankid.php'),
            ], 'config');

            $this->publishes([
                __DIR__.'/../bankid_certificates' => base_path('bankid_certificates'),
            ], 'config');
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/config.php', 'bankid');

        $this->setupBindings();
        $this->mergeLoggingChannels();
    }

    protected function mergeLoggingChannels(): void
    {
        $packageChannels = config('bankid.logging.channels', []);
        $appChannels = config('logging.channels', []);

        config(['logging.channels' => array_merge($packageChannels, $appChannels)]);
    }

    protected function setupBindings(): void
    {
        $this->app->bind(BankIdClient::class, fn (): BankIdClient => BankIdClient::fromConfig());

        $this->app->bind(RpApi::class, fn (Application $app): RpApi => new RpApi($app->make(BankIdClient::class)));

        $this->app->bind(TransactionStore::class, fn (Application $app): TransactionStore => new SessionTransactionStore(
            $app->make('session.store'),
            config('bankid.transaction_session_key', 'bankid_transaction'),
        ));

        $this->app->bind(BankIDService::class, fn (Application $app): BankIDService => new BankIDService(
            $app->make(RpApi::class),
            $app->make(TransactionStore::class),
            config('bankid.log_completions', true)
                ? $app->make('log')->channel(BankIDService::LOG_CHANNEL_COMPLETIONS)
                : null,
        ));

        $this->app->bind('bankid', fn (Application $app): BankIDService => $app->make(BankIDService::class));
    }
}

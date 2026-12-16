<?php

namespace Jgroup\BankID;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Service\BankIDService;
use Jgroup\BankID\Service\SessionTransactionStore;
use Jgroup\BankID\Service\TransactionStore;

class BankIDServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/bankid.php', 'bankid');

        $this->app->bind(BankIdClient::class, fn (): BankIdClient => BankIdClient::fromConfig());

        $this->app->bind(TransactionStore::class, fn (Application $app): TransactionStore => new SessionTransactionStore(
            $app->make('session.store'),
            config()->string('bankid.transaction_session_key', 'bankid_transaction'),
        ));

        $this->app->bind(BankIDService::class, function (Application $app): BankIDService {
            $channel = config('bankid.completion_log_channel');

            return new BankIDService(
                $app->make(BankIdClient::class),
                $app->make(TransactionStore::class),
                is_string($channel) ? $app->make('log')->channel($channel) : null,
            );
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'bankid');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/bankid.php' => config_path('bankid.php'),
                __DIR__.'/../bankid_certificates' => base_path('bankid_certificates'),
            ], 'bankid-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/bankid'),
            ], 'bankid-lang');
        }
    }
}

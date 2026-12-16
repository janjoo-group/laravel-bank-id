<?php

namespace Jgroup\BankID\Facades;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Facade;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\UserVisibleDataFormat;
use Jgroup\BankID\Http\CancelResponse;
use Jgroup\BankID\Http\CollectResponse;
use Jgroup\BankID\Http\TransactionResponse;
use Jgroup\BankID\Service\BankIDService;
use Jgroup\BankID\Service\Transaction;
use Jgroup\BankID\Testing\FakeBankIdClient;

/**
 * @method static TransactionResponse auth(string $endUserIp, ?string $userVisibleData = null, ?UserVisibleDataFormat $userVisibleDataFormat = null, ?string $userNonVisibleData = null, array<string, mixed>|null $requirement = null, ?string $returnUrl = null)
 * @method static TransactionResponse sign(string $endUserIp, string $userVisibleData, ?UserVisibleDataFormat $userVisibleDataFormat = null, ?string $userNonVisibleData = null, array<string, mixed>|null $requirement = null, ?string $returnUrl = null)
 * @method static TransactionResponse start(AuthRequest|SignRequest $request)
 * @method static CollectResponse collect()
 * @method static CancelResponse cancel()
 * @method static Transaction|null transaction()
 * @method static void forget()
 * @method static BankIDService withCertificate(string $certPath, string $certKeyPath)
 *
 * @see BankIDService
 */
class BankID extends Facade
{
    /**
     * Use BankID without BankID: see FakeBankIdClient.
     */
    public static function fake(): FakeBankIdClient
    {
        $fake = new FakeBankIdClient(app(Repository::class));

        app()->instance(BankIdClient::class, $fake);
        static::clearResolvedInstance(BankIDService::class);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return BankIDService::class;
    }
}

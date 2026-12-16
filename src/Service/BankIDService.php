<?php

namespace Jgroup\BankID\Service;

use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdException;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\Data\AuthRequest;
use Jgroup\BankID\Data\OrderRequest;
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\TransactionType;
use Jgroup\BankID\Enums\UserVisibleDataFormat;
use Jgroup\BankID\Http\CancelResponse;
use Jgroup\BankID\Http\CollectResponse;
use Jgroup\BankID\Http\TransactionResponse;
use Psr\Log\LoggerInterface;

/**
 * One user's BankID order, from start to result, with the transaction kept in their session. The
 * responses can be returned as they are from a route, in the shape <jgroup-bank-id> expects.
 *
 * @phpstan-import-type Requirement from OrderRequest
 */
class BankIDService
{
    /**
     * @param  LoggerInterface|null  $completionLogger  receives completed orders, which contain
     *                                                  personal data
     */
    public function __construct(
        private readonly BankIdClient $client,
        private readonly TransactionStore $store,
        private readonly ?LoggerInterface $completionLogger = null,
    ) {}

    /**
     * Identify the user. See start() for BankID's other options.
     *
     * @param  Requirement|null  $requirement
     *
     * @throws BankIdException
     */
    public function auth(
        string $endUserIp,
        ?string $userVisibleData = null,
        ?UserVisibleDataFormat $userVisibleDataFormat = null,
        ?string $userNonVisibleData = null,
        ?array $requirement = null,
        ?string $returnUrl = null,
    ): TransactionResponse {
        return $this->start(new AuthRequest($endUserIp, $userVisibleData, $userVisibleDataFormat, $userNonVisibleData, $requirement, $returnUrl));
    }

    /**
     * Have the user sign a text. See start() for BankID's other options.
     *
     * @param  Requirement|null  $requirement
     *
     * @throws BankIdException
     */
    public function sign(
        string $endUserIp,
        string $userVisibleData,
        ?UserVisibleDataFormat $userVisibleDataFormat = null,
        ?string $userNonVisibleData = null,
        ?array $requirement = null,
        ?string $returnUrl = null,
    ): TransactionResponse {
        return $this->start(new SignRequest($endUserIp, $userVisibleData, $userVisibleDataFormat, $userNonVisibleData, $requirement, $returnUrl));
    }

    /**
     * Start an order, in place of the one the user may already have open here.
     *
     * @throws BankIdException
     */
    public function start(AuthRequest|SignRequest $request): TransactionResponse
    {
        if ($this->transaction()?->status()->isFinished() === false) {
            $this->cancel();
        }

        $this->forget();

        $transaction = $request instanceof SignRequest
            ? Transaction::started(TransactionType::Sign, $this->client->sign($request))
            : Transaction::started(TransactionType::Auth, $this->client->auth($request));

        $this->store->put($transaction);

        return new TransactionResponse($transaction);
    }

    /**
     * The state of the order. A finished order stays available until forget() is called.
     *
     * While BankID is briefly unavailable this is the last known state: the user may be signing
     * right now, and the result can still be collected afterwards.
     *
     * @throws BankIdException
     * @throws NoTransactionException
     */
    public function collect(): CollectResponse
    {
        $transaction = $this->transaction() ?? throw new NoTransactionException;

        if (! $transaction->shouldBeCollected()) {
            return new CollectResponse($transaction);
        }

        try {
            $transaction = $transaction->withCollected($this->client->collect($transaction->order->orderRef));
        } catch (BankIdRequestException $exception) {
            $this->forget();

            throw $exception;
        } catch (BankIdUnavailableException $exception) {
            return $exception->isTemporary() && ! $transaction->hasOutlivedItsOrder()
                ? new CollectResponse($transaction)
                : throw $exception;
        }

        $this->store->put($transaction);

        if ($transaction->isComplete()) {
            $this->completionLogger?->info('BankID order completed.', $transaction->collected?->toArray() ?? []);
        }

        return new CollectResponse($transaction);
    }

    /**
     * Cancel the order. It is forgotten here even if BankID could not cancel it, so a result
     * that still comes is never used.
     */
    public function cancel(): CancelResponse
    {
        $transaction = $this->transaction();
        $this->forget();

        if ($transaction === null) {
            return new CancelResponse(false);
        }

        try {
            $this->client->cancel($transaction->order->orderRef);
        } catch (BankIdException) {
            return new CancelResponse(false);
        }

        return new CancelResponse(true);
    }

    public function transaction(): ?Transaction
    {
        return $this->store->get();
    }

    /**
     * Forget the order, once its result has been used. The result contains personal data, and
     * must not be usable twice.
     */
    public function forget(): void
    {
        $this->store->forget();
    }

    /**
     * The same service with another relying party's certificate than the configured one.
     */
    public function withCertificate(string $certPath, string $certKeyPath): self
    {
        return new self($this->client->withCertificate($certPath, $certKeyPath), $this->store, $this->completionLogger);
    }
}

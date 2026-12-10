<?php

namespace Jgroup\BankID\RpApi;

use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdException;
use Jgroup\BankID\RpApi\Models\AuthRequest;
use Jgroup\BankID\RpApi\Models\CancelRequest;
use Jgroup\BankID\RpApi\Models\CollectRequest;
use Jgroup\BankID\RpApi\Models\CollectResponse;
use Jgroup\BankID\RpApi\Models\SignRequest;
use Jgroup\BankID\RpApi\Models\StartTransactionResponse;

/**
 * The v1 API used by BankIDService: returns null (or false) when BankID fails, and keeps the
 * failure in getLastError(). New code that needs error codes should use BankIdClient directly.
 */
class RpApi
{
    protected ?BankIdException $lastError = null;

    public function __construct(protected BankIdClient $client) {}

    public function auth(AuthRequest $request): ?StartTransactionResponse
    {
        return $this->attempt(fn (): StartTransactionResponse => $this->client->auth($request));
    }

    public function sign(SignRequest $request): ?StartTransactionResponse
    {
        return $this->attempt(fn (): StartTransactionResponse => $this->client->sign($request));
    }

    public function collect(CollectRequest $request): ?CollectResponse
    {
        return $this->attempt(fn (): CollectResponse => $this->client->collect($request));
    }

    public function cancel(CancelRequest $request): bool
    {
        return $this->attempt(function () use ($request): bool {
            $this->client->cancel($request);

            return true;
        }) ?? false;
    }

    /**
     * The error of the most recent failed call, with BankID's errorCode when there was one.
     */
    public function getLastError(): ?BankIdException
    {
        return $this->lastError;
    }

    public function getClient(): BankIdClient
    {
        return $this->client;
    }

    public function setCertificatePaths(string $certPath, string $certKeyPath): void
    {
        $this->client = $this->client->withCertificate($certPath, $certKeyPath);
    }

    /**
     * Kept from v1: the certificate options sent with each request.
     *
     * @return array{cert?: string, ssl_key?: string}
     */
    public function getAdditionalGuzzleOptions(): array
    {
        return array_filter($this->client->certificatePaths());
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T|null
     */
    protected function attempt(callable $call): mixed
    {
        $this->lastError = null;

        try {
            return $call();
        } catch (BankIdException $exception) {
            $this->lastError = $exception;

            return null;
        }
    }
}

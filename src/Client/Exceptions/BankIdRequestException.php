<?php

namespace Jgroup\BankID\Client\Exceptions;

use Illuminate\Http\Response;

/**
 * BankID rejected the request (HTTP 4xx), for example `alreadyInProgress`, `invalidParameters`
 * or `notFound`. The same request will not succeed if it is sent again.
 */
class BankIdRequestException extends BankIdException
{
    /**
     * The user having another order open is not an error in the application. Everything else is
     * reported as usual (Laravel goes on to do that when this returns false).
     */
    public function report(): bool
    {
        return $this->isAlreadyInProgress();
    }

    public function isAlreadyInProgress(): bool
    {
        return $this->errorCode === 'alreadyInProgress';
    }

    protected function responseStatus(): int
    {
        return $this->isAlreadyInProgress() ? Response::HTTP_CONFLICT : Response::HTTP_BAD_GATEWAY;
    }

    protected function userMessage(): string
    {
        return $this->isAlreadyInProgress() ? __('bankid::messages.already_in_progress') : __('bankid::messages.rejected');
    }
}

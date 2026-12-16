<?php

namespace Jgroup\BankID\Client\Exceptions;

use Illuminate\Http\Response;

/**
 * BankID could not be reached, or failed to handle the request (HTTP 5xx, `requestTimeout`).
 */
class BankIdUnavailableException extends BankIdException
{
    /**
     * Whether BankID is only briefly out of reach or under maintenance. An ongoing order is then
     * unaffected, and BankID asks for the request to be sent again without telling the user.
     */
    public function isTemporary(): bool
    {
        return in_array($this->httpStatus, [null, Response::HTTP_BAD_GATEWAY, Response::HTTP_SERVICE_UNAVAILABLE, Response::HTTP_GATEWAY_TIMEOUT], true);
    }

    protected function responseStatus(): int
    {
        return Response::HTTP_SERVICE_UNAVAILABLE;
    }

    protected function userMessage(): string
    {
        return __('bankid::messages.unavailable');
    }
}

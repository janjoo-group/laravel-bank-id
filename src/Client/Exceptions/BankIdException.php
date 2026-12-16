<?php

namespace Jgroup\BankID\Client\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * Base class for errors from BankID. Left uncaught in a request, it is answered as JSON with a
 * message that can be shown to the user and BankID's error code (or "unavailable" when it gave
 * none); the exception's own message is for the log.
 *
 * @see https://developers.bankid.com/api-references/auth--sign/error-codes
 */
abstract class BankIdException extends RuntimeException
{
    /**
     * @param  string|null  $errorCode  BankID's own, such as alreadyInProgress
     * @param  string|null  $details  BankID's own; may mention the user, so it is in neither the
     *                                message nor the response
     */
    final public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?string $details = null,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    abstract protected function responseStatus(): int;

    abstract protected function userMessage(): string;

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->userMessage(), 'error' => $this->errorCode ?? 'unavailable'], $this->responseStatus());
    }
}

<?php

namespace Jgroup\BankID\Client\Exceptions;

use RuntimeException;

/**
 * Base class for errors from the BankID RP API.
 *
 * @see https://developers.bankid.com/api-references/auth--sign/errors
 */
abstract class BankIdException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?string $details = null,
        public readonly ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }
}

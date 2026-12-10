<?php

namespace Jgroup\BankID\Client\Exceptions;

/**
 * BankID rejected the request (HTTP 4xx), for example `alreadyInProgress`, `invalidParameters`
 * or `notFound`. Retrying the same request will not help.
 */
class BankIdRequestException extends BankIdException {}

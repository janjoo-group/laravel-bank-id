<?php

namespace Jgroup\BankID\Client\Exceptions;

/**
 * BankID could not be reached or answered with a server error (`internalError`, `maintenance`,
 * HTTP 5xx). The request may succeed if retried later.
 */
class BankIdUnavailableException extends BankIdException {}

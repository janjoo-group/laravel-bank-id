<?php

namespace Jgroup\BankID\Service;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * There is no order to collect: none was started, or it has been cancelled or forgotten.
 */
class NoTransactionException extends RuntimeException implements ShouldntReport
{
    public function __construct()
    {
        parent::__construct('There is no BankID transaction to collect.');
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => __('bankid::messages.no_transaction'), 'error' => 'noTransaction'], JsonResponse::HTTP_NOT_FOUND);
    }
}

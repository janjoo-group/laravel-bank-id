<?php

namespace Jgroup\BankID\Http;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;

final readonly class CancelResponse implements Responsable
{
    /**
     * @param  bool  $wasCancelled  false when there was no order, or BankID could not cancel it.
     *                              The browser is not told: either way, there is no order any more.
     */
    public function __construct(public bool $wasCancelled) {}

    public function toResponse($request): JsonResponse
    {
        return new JsonResponse([]);
    }
}

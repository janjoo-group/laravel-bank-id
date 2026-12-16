<?php

namespace Jgroup\BankID\Http;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;

final readonly class CancelResponse implements Responsable
{
    /**
     * @param  bool  $wasCancelled  false when there was no order, or BankID could not cancel it
     */
    public function __construct(public bool $wasCancelled) {}

    public function toResponse($request): JsonResponse
    {
        return new JsonResponse([], $this->wasCancelled ? JsonResponse::HTTP_OK : JsonResponse::HTTP_BAD_REQUEST);
    }
}

<?php

namespace Jgroup\BankID\Http;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Jgroup\BankID\Service\Transaction;

/**
 * A started order, as <jgroup-bank-id> expects it.
 *
 * @implements Arrayable<string, string>
 */
final readonly class TransactionResponse implements Arrayable, Responsable
{
    public function __construct(public Transaction $transaction) {}

    /**
     * @return array{transactionId: string, autoStartToken: string}
     */
    public function toArray(): array
    {
        return [
            'transactionId' => $this->transaction->id,
            'autoStartToken' => $this->transaction->order->autoStartToken,
        ];
    }

    public function toResponse($request): JsonResponse
    {
        return new JsonResponse($this->toArray());
    }
}

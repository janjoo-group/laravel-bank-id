<?php

namespace Jgroup\BankID\Http;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Jgroup\BankID\Data\CompletionData;
use Jgroup\BankID\Enums\OrderStatus;
use Jgroup\BankID\Service\Transaction;

/**
 * The state of an order, as <jgroup-bank-id> expects it. The browser gets the user's name and a
 * masked personal number; the full result is in $completionData.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class CollectResponse implements Arrayable, Responsable
{
    public OrderStatus $status;

    public ?string $hintCode;

    public ?string $qrCode;

    public ?CompletionData $completionData;

    /**
     * @param  array<string, mixed>  $data  the application's own additions to the response
     */
    public function __construct(public Transaction $transaction, private array $data = [])
    {
        $this->status = $transaction->status();
        $this->hintCode = $transaction->hintCode();
        $this->qrCode = $transaction->qrCode();
        $this->completionData = $transaction->completionData();
    }

    public function isComplete(): bool
    {
        return $this->status === OrderStatus::Complete;
    }

    /**
     * Add to the response, for example an error when the user has no account.
     *
     * @param  array<string, mixed>  $data
     */
    public function withData(array $data): self
    {
        return new self($this->transaction, $data);
    }

    public function toArray(): array
    {
        $user = $this->completionData?->user;

        return array_filter([
            ...$this->data,
            'transactionId' => $this->transaction->id,
            'hintCode' => $this->hintCode,
            'status' => $this->status->value,
            'qrCode' => $this->qrCode,
            'completionResponse' => $user !== null ? ['name' => $user->name, 'personalNumber' => $user->maskedPersonalNumber()] : null,
        ], fn (mixed $value, string $key): bool => $value !== null || array_key_exists($key, $this->data), ARRAY_FILTER_USE_BOTH);
    }

    public function toResponse($request): JsonResponse
    {
        return new JsonResponse($this->toArray());
    }
}

<?php

namespace Jgroup\BankID\Data;

use Illuminate\Contracts\Support\Arrayable;
use Jgroup\BankID\Enums\OrderStatus;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class CollectedOrder implements Arrayable
{
    /**
     * @param  string|null  $hintCode  why the order is pending or failed. A string and not an
     *                                 enum: BankID adds hint codes without notice.
     * @param  CompletionData|null  $completionData  always present on a complete order
     */
    public function __construct(
        public string $orderRef,
        public OrderStatus $status,
        public ?string $hintCode = null,
        public ?CompletionData $completionData = null,
    ) {
        if ($status === OrderStatus::Complete && $completionData === null) {
            throw new UnexpectedValueException('A complete BankID order must have completion data.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): self
    {
        return new self(
            $data['orderRef'] ?? null,
            OrderStatus::from($data['status'] ?? ''),
            $data['hintCode'] ?? null,
            isset($data['completionData']) ? CompletionData::fromArray($data['completionData']) : null,
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'orderRef' => $this->orderRef,
            'status' => $this->status->value,
            'hintCode' => $this->hintCode,
            'completionData' => $this->completionData?->toArray(),
        ], fn (mixed $value): bool => $value !== null);
    }
}

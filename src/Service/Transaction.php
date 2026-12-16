<?php

namespace Jgroup\BankID\Service;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use Jgroup\BankID\Client\AnimatedQrCode;
use Jgroup\BankID\Data\CollectedOrder;
use Jgroup\BankID\Data\CompletionData;
use Jgroup\BankID\Data\StartedOrder;
use Jgroup\BankID\Enums\OrderStatus;
use Jgroup\BankID\Enums\TransactionType;

/**
 * A BankID order as the application follows it: what it was started with and what BankID last
 * said about it. Its array form holds only scalars, so any session driver or serialization can
 * keep it; that form contains personal data once the order is complete.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Transaction implements Arrayable
{
    /**
     * The user has not opened the order yet: BankID's first hint code, and the only one with
     * which the QR code is of any use.
     */
    private const OUTSTANDING = 'outstandingTransaction';

    /**
     * BankID forgets an order within five minutes.
     */
    private const ORDER_LIFETIME_SECONDS = 300;

    /**
     * How often BankID wants collect to be called.
     */
    private const COLLECT_INTERVAL_SECONDS = 2;

    private const TIME_FORMAT = 'Y-m-d\TH:i:s.uP';

    /**
     * @param  string  $id  the application's own id, which can be sent to the browser
     */
    public function __construct(
        public string $id,
        public TransactionType $type,
        public StartedOrder $order,
        public CarbonImmutable $startedAt,
        public ?CollectedOrder $collected = null,
        public ?CarbonImmutable $collectedAt = null,
    ) {}

    public static function started(TransactionType $type, StartedOrder $order): self
    {
        return new self((string) Str::uuid(), $type, $order, CarbonImmutable::now());
    }

    public function withCollected(CollectedOrder $collected): self
    {
        return new self($this->id, $this->type, $this->order, $this->startedAt, $collected, CarbonImmutable::now());
    }

    public function isAuth(): bool
    {
        return $this->type === TransactionType::Auth;
    }

    public function isSign(): bool
    {
        return $this->type === TransactionType::Sign;
    }

    public function status(): OrderStatus
    {
        return $this->collected->status ?? OrderStatus::Pending;
    }

    public function isComplete(): bool
    {
        return $this->status() === OrderStatus::Complete;
    }

    public function hintCode(): ?string
    {
        return $this->collected === null ? self::OUTSTANDING : $this->collected->hintCode;
    }

    public function completionData(): ?CompletionData
    {
        return $this->collected?->completionData;
    }

    /**
     * The QR code to show right now, or null once the user has opened the order.
     */
    public function qrCode(): ?string
    {
        return $this->status() === OrderStatus::Pending && $this->hintCode() === self::OUTSTANDING
            ? AnimatedQrCode::forStartTime($this->order->qrStartToken, $this->order->qrStartSecret, $this->startedAt)
            : null;
    }

    /**
     * Whether to ask BankID again. A finished order can only be collected once, and the browser
     * asks more often than BankID wants to, to keep the QR code moving.
     */
    public function shouldBeCollected(): bool
    {
        return ! $this->status()->isFinished()
            && ($this->collectedAt === null || $this->collectedAt->addSeconds(self::COLLECT_INTERVAL_SECONDS)->lessThanOrEqualTo(CarbonImmutable::now()));
    }

    public function hasOutlivedItsOrder(): bool
    {
        return $this->startedAt->addSeconds(self::ORDER_LIFETIME_SECONDS)->isPast();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            TransactionType::from($data['type']),
            StartedOrder::fromArray($data['order']),
            CarbonImmutable::parse($data['startedAt']),
            isset($data['collected']) ? CollectedOrder::fromArray($data['collected']) : null,
            isset($data['collectedAt']) ? CarbonImmutable::parse($data['collectedAt']) : null,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'order' => $this->order->toArray(),
            'startedAt' => $this->startedAt->format(self::TIME_FORMAT),
            'collected' => $this->collected?->toArray(),
            'collectedAt' => $this->collectedAt?->format(self::TIME_FORMAT),
        ];
    }
}

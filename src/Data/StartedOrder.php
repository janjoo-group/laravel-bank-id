<?php

namespace Jgroup\BankID\Data;

use Illuminate\Contracts\Support\Arrayable;
use SensitiveParameter;

/**
 * BankID's answer to a started order. The qrStartSecret must never leave the server.
 *
 * @implements Arrayable<string, string>
 */
final readonly class StartedOrder implements Arrayable
{
    public function __construct(
        public string $orderRef,
        public string $autoStartToken,
        public string $qrStartToken,
        #[SensitiveParameter]
        public string $qrStartSecret,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): self
    {
        return new self(
            $data['orderRef'] ?? null,
            $data['autoStartToken'] ?? null,
            $data['qrStartToken'] ?? null,
            $data['qrStartSecret'] ?? null,
        );
    }

    /**
     * @return array{orderRef: string, autoStartToken: string, qrStartToken: string, qrStartSecret: string}
     */
    public function toArray(): array
    {
        return [
            'orderRef' => $this->orderRef,
            'autoStartToken' => $this->autoStartToken,
            'qrStartToken' => $this->qrStartToken,
            'qrStartSecret' => $this->qrStartSecret,
        ];
    }
}

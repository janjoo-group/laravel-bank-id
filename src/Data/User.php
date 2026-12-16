<?php

namespace Jgroup\BankID\Data;

use Illuminate\Contracts\Support\Arrayable;
use SensitiveParameter;

/**
 * @implements Arrayable<string, string>
 */
final readonly class User implements Arrayable
{
    /**
     * @param  string  $personalNumber  twelve digits: YYYYMMDDNNNN
     */
    public function __construct(
        #[SensitiveParameter]
        public string $personalNumber,
        #[SensitiveParameter]
        public string $name,
        #[SensitiveParameter]
        public string $givenName = '',
        #[SensitiveParameter]
        public string $surname = '',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): self
    {
        return new self(
            $data['personalNumber'] ?? null,
            trim($data['name'] ?? ''),
            $data['givenName'] ?? '',
            $data['surname'] ?? '',
        );
    }

    /**
     * The personal number without its last four digits: 19900101-XXXX.
     */
    public function maskedPersonalNumber(): string
    {
        return substr($this->personalNumber, 0, -4).'-XXXX';
    }

    /**
     * @return array{personalNumber: string, name: string, givenName: string, surname: string}
     */
    public function toArray(): array
    {
        return [
            'personalNumber' => $this->personalNumber,
            'name' => $this->name,
            'givenName' => $this->givenName,
            'surname' => $this->surname,
        ];
    }
}

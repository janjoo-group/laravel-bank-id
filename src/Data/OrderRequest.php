<?php

namespace Jgroup\BankID\Data;

use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use Jgroup\BankID\Enums\UserVisibleDataFormat;

/**
 * What an order is started with. Texts are given as they are: they are base64-encoded when sent.
 *
 * @phpstan-type Requirement array{
 *     personalNumber?: string,
 *     pinCode?: bool,
 *     stepUp?: list<'mrtd'|'face'>,
 *     mrtd?: bool,
 *     certificatePolicies?: list<string>,
 *     cardReader?: 'class1'|'class2',
 * }
 * @phpstan-type Web array{referringDomain?: string, userAgent?: string, deviceIdentifier?: string}
 * @phpstan-type App array{appIdentifier?: string, deviceOS?: string, deviceModelName?: string, deviceIdentifier?: string}
 *
 * @implements Arrayable<string, mixed>
 *
 * @see https://developers.bankid.com/api-references/auth--sign/auth
 */
abstract readonly class OrderRequest implements Arrayable
{
    /**
     * @param  string  $endUserIp  the user's IP address as the application sees it
     * @param  Requirement|null  $requirement
     * @param  string|null  $returnUrl  where BankID sends the user back to after a same-device
     *                                  order; BankID recommends a nonce in its fragment, tied to
     *                                  the user's session
     * @param  bool  $returnRisk  ask for a risk assessment in the completion data
     * @param  Web|null  $web  the browser the order is started from
     * @param  App|null  $app  the app the order is started from, instead of $web
     */
    public function __construct(
        public string $endUserIp,
        public ?string $userVisibleData = null,
        public ?UserVisibleDataFormat $userVisibleDataFormat = null,
        public ?string $userNonVisibleData = null,
        public ?array $requirement = null,
        public ?string $returnUrl = null,
        public bool $returnRisk = false,
        public ?array $web = null,
        public ?array $app = null,
    ) {
        if ($web !== null && $app !== null) {
            throw new InvalidArgumentException('A BankID order is started from either a web page or an app, not both.');
        }
    }

    public function toArray(): array
    {
        return array_filter([
            'endUserIp' => $this->endUserIp,
            'userVisibleData' => $this->userVisibleData !== null ? base64_encode($this->userVisibleData) : null,
            'userVisibleDataFormat' => $this->userVisibleDataFormat?->value,
            'userNonVisibleData' => $this->userNonVisibleData !== null ? base64_encode($this->userNonVisibleData) : null,
            'requirement' => $this->requirement,
            'returnUrl' => $this->returnUrl,
            'returnRisk' => $this->returnRisk ?: null,
            'web' => $this->web,
            'app' => $this->app,
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }
}

<?php

namespace Jgroup\BankID\Data;

use Illuminate\Contracts\Support\Arrayable;
use Jgroup\BankID\Enums\Risk;
use Jgroup\BankID\Signature\DigitalSignature;
use Jgroup\BankID\Signature\UnreadableSignatureException;
use SensitiveParameter;

/**
 * Who completed the order, and the signature that proves it. BankID recommends keeping this for
 * audit: it does not keep it for you.
 *
 * @implements Arrayable<string, mixed>
 *
 * @see https://developers.bankid.com/api-references/auth--sign/collect
 */
final readonly class CompletionData implements Arrayable
{
    /**
     * @param  string|null  $deviceIpAddress  the IP address BankID saw; in a same-device order it
     *                                        can be compared with the one your application saw
     * @param  string|null  $deviceUhi  unique identifier of the user's device
     * @param  string|null  $signature  base64-encoded XML, see digitalSignature()
     * @param  string|null  $ocspResponse  base64-encoded
     * @param  bool|null  $mrtdChecked  whether an identity document was checked, when asked for
     * @param  bool|null  $faceChecked  whether the user's face was checked, when asked for
     */
    public function __construct(
        public User $user,
        public ?string $deviceIpAddress = null,
        public ?string $deviceUhi = null,
        public ?string $bankIdIssueDate = null,
        #[SensitiveParameter]
        public ?string $signature = null,
        #[SensitiveParameter]
        public ?string $ocspResponse = null,
        public ?bool $mrtdChecked = null,
        public ?bool $faceChecked = null,
        public ?Risk $risk = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(#[SensitiveParameter] array $data): self
    {
        return new self(
            User::fromArray($data['user'] ?? []),
            $data['device']['ipAddress'] ?? null,
            $data['device']['uhi'] ?? null,
            $data['bankIdIssueDate'] ?? null,
            $data['signature'] ?? null,
            $data['ocspResponse'] ?? null,
            $data['stepUp']['mrtd'] ?? null,
            $data['stepUp']['face'] ?? null,
            Risk::tryFrom($data['risk'] ?? ''),
        );
    }

    /**
     * What the user signed.
     *
     * @throws UnreadableSignatureException
     */
    public function digitalSignature(): DigitalSignature
    {
        return DigitalSignature::fromBase64((string) $this->signature);
    }

    /**
     * The same shape as BankID's own completionData.
     */
    public function toArray(): array
    {
        $withoutNulls = fn (array $values): array => array_filter($values, fn (mixed $value): bool => $value !== null && $value !== []);

        return $withoutNulls([
            'user' => $this->user->toArray(),
            'device' => $withoutNulls(['ipAddress' => $this->deviceIpAddress, 'uhi' => $this->deviceUhi]),
            'bankIdIssueDate' => $this->bankIdIssueDate,
            'stepUp' => $withoutNulls(['mrtd' => $this->mrtdChecked, 'face' => $this->faceChecked]),
            'signature' => $this->signature,
            'ocspResponse' => $this->ocspResponse,
            'risk' => $this->risk?->value,
        ]);
    }
}

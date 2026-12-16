<?php

namespace Jgroup\BankID\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Jgroup\BankID\Facades\BankID;
use Jgroup\BankID\Signature\UnreadableSignatureException;

/**
 * The submitted transaction id is that of the user's own, completed signing of exactly this text.
 *
 * Laravel skips a rule like this one when the field is missing: put 'required' before it.
 */
class SignCompleted implements ValidationRule
{
    public function __construct(private readonly string $userVisibleData) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->isSigned($value)) {
            $fail('bankid::messages.not_signed')->translate();
        }
    }

    private function isSigned(mixed $transactionId): bool
    {
        $transaction = BankID::transaction();

        if ($transaction === null || $transaction->id !== $transactionId || ! $transaction->isSign()) {
            return false;
        }

        try {
            return $transaction->completionData()?->digitalSignature()->userVisibleData === $this->userVisibleData;
        } catch (UnreadableSignatureException) {
            return false;
        }
    }
}

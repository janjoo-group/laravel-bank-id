<?php

namespace Jgroup\BankID\Service;

use Illuminate\Contracts\Session\Session;
use Jgroup\BankID\Service\Models\BankIDTransaction;

class SessionTransactionStore implements TransactionStore
{
    public function __construct(
        private readonly Session $session,
        private readonly string $key = 'bankid_transaction',
    ) {}

    public function get(): ?BankIDTransaction
    {
        $transaction = $this->session->get($this->key);

        return $transaction instanceof BankIDTransaction ? $transaction : null;
    }

    public function put(?BankIDTransaction $transaction): void
    {
        $this->session->put($this->key, $transaction);
    }
}

<?php

namespace Jgroup\BankID\Service;

use Illuminate\Contracts\Session\Session;

class SessionTransactionStore implements TransactionStore
{
    public function __construct(
        private readonly Session $session,
        private readonly string $key = 'bankid_transaction',
    ) {}

    public function get(): ?Transaction
    {
        $transaction = $this->session->get($this->key);

        return is_array($transaction) ? Transaction::fromArray($transaction) : null;
    }

    public function put(Transaction $transaction): void
    {
        $this->session->put($this->key, $transaction->toArray());
    }

    public function forget(): void
    {
        $this->session->forget($this->key);
    }
}

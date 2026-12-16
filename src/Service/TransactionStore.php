<?php

namespace Jgroup\BankID\Service;

/**
 * Where BankIDService keeps the current transaction. The default is the user's session; bind
 * another implementation to keep it elsewhere (for example in a database row).
 */
interface TransactionStore
{
    public function get(): ?Transaction;

    public function put(Transaction $transaction): void;

    public function forget(): void;
}

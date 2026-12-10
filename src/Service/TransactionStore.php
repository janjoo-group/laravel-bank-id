<?php

namespace Jgroup\BankID\Service;

use Jgroup\BankID\Service\Models\BankIDTransaction;

/**
 * Where BankIDService keeps the current transaction. The default is the user's session; bind
 * another implementation to keep transactions elsewhere (for example in a database row).
 */
interface TransactionStore
{
    public function get(): ?BankIDTransaction;

    public function put(?BankIDTransaction $transaction): void;
}

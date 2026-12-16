<?php

namespace Jgroup\BankID\Enums;

enum TransactionType: string
{
    case Auth = 'auth';
    case Sign = 'sign';
}

<?php

namespace Jgroup\BankID\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Failed = 'failed';
    case Complete = 'complete';

    public function isFinished(): bool
    {
        return $this !== self::Pending;
    }
}

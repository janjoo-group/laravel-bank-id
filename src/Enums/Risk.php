<?php

namespace Jgroup\BankID\Enums;

/**
 * BankID's assessment of a completed order, when it was started with returnRisk.
 */
enum Risk: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';
}

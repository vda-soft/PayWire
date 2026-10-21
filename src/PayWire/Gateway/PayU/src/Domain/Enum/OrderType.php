<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Enum;

enum OrderType: string
{
    case Purchase = 'PURCHASE';
    case AccFunding = 'ACC_FUNDING';
    case Loan = 'LOAN';
}

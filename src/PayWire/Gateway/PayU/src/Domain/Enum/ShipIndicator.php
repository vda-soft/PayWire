<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Enum;

enum ShipIndicator: string
{
    case BillingAddress = 'BILLING_ADDRESS';
    case VerifiedAddress = 'VERIFIED_ADDRESS';
    case OtherAddress = 'OTHER_ADDRESS';
    case ShipToStore = 'SHIP_TO_STORE';
    case DigitalGoods = 'DIGITAL_GOODS';
    case Tickets = 'TICKETS';
    case NotShipped = 'NOT_SHIPPED';
}

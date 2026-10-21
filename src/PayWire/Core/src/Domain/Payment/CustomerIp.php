<?php

declare(strict_types=1);

namespace PayWire\Core\Domain\Payment;

use Webmozart\Assert\Assert;

final readonly class CustomerIp
{
    public function __construct(
        public string $value,
    ) {
        Assert::ip($value, 'Invalid IP address');
        Assert::notSame($value, '0.0.0.0', 'Invalid IP address');
    }
}

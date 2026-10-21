<?php

declare(strict_types=1);

namespace PayWire\Core\Domain\Payment;

final class CustomerIpNotResolvable extends \LogicException
{
    public function __construct(string $reason)
    {
        parent::__construct(\sprintf('Cannot resolve customer IP: %s', $reason));
    }
}

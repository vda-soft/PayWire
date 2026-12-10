<?php

declare(strict_types=1);

namespace PayWire\Core\Domain\Payment;

/**
 * @throws CustomerIpNotResolvable
 */
interface CustomerIpResolver
{
    public function resolve(): CustomerIp;
}

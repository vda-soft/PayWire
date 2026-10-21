<?php

declare(strict_types=1);

namespace PayWire\Core\Tests\Domain\Payment;

use PayWire\Core\Domain\Payment\CustomerIp;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class CustomerIpTest extends TestCase
{
    public function testAcceptsIpv4(): void
    {
        self::assertSame('147.135.116.156', (new CustomerIp('147.135.116.156'))->value);
    }

    public function testAcceptsIpv6(): void
    {
        self::assertSame('2001:db8::1', (new CustomerIp('2001:db8::1'))->value);
    }

    public function testRejectsUnspecifiedAddress(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Invalid IP address');

        new CustomerIp('0.0.0.0');
    }

    public function testRejectsMalformedValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Invalid IP address');

        new CustomerIp('not-an-ip');
    }

    public function testRejectsEmptyValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Invalid IP address');

        new CustomerIp('');
    }
}

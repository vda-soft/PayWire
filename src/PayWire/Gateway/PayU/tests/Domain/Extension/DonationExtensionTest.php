<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Extension\DonationExtension;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class DonationExtensionTest extends TestCase
{
    public function testJsonSerializeOmitsEmptyDonation(): void
    {
        self::assertSame([], (new DonationExtension())->jsonSerialize());
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $extension = new DonationExtension(amount: 100, organizationId: 'org-1');

        self::assertSame(
            ['donation' => ['amount' => 100, 'organizationId' => 'org-1']],
            $extension->jsonSerialize()
        );
    }

    public function testJsonSerializeWrapsOnlySetFields(): void
    {
        $extension = new DonationExtension(organizationId: 'org-1');

        self::assertSame(['donation' => ['organizationId' => 'org-1']], $extension->jsonSerialize());
    }

    public function testNegativeAmountThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Amount cannot be negative');

        new DonationExtension(amount: -1);
    }
}

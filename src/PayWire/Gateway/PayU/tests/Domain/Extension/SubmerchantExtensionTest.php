<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Extension\SubmerchantExtension;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class SubmerchantExtensionTest extends TestCase
{
    public function testJsonSerializeWrapsInSubmerchantKey(): void
    {
        $extension = new SubmerchantExtension('sub-1');

        self::assertSame(['submerchant' => ['id' => 'sub-1']], $extension->jsonSerialize());
    }

    public function testEmptyIdThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Submerchant ID cannot be empty');

        new SubmerchantExtension('');
    }
}

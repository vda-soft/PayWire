<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Enum\PayMethodType;
use PayWire\Gateway\PayU\Domain\Extension\PayMethodsExtension;
use PayWire\Gateway\PayU\Domain\PayMethod;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class PayMethodsExtensionTest extends TestCase
{
    public function testJsonSerializeWrapsInPayMethodKey(): void
    {
        $extension = new PayMethodsExtension([
            PayMethod::of(PayMethodType::Pbl, 'c'),
            PayMethod::of(PayMethodType::Pbl, 'blik'),
        ]);

        self::assertSame(
            [
                'payMethods' => [
                    'payMethod' => [
                        ['type' => 'PBL', 'value' => 'c'],
                        ['type' => 'PBL', 'value' => 'blik'],
                    ],
                ],
            ],
            $extension->jsonSerialize()
        );
    }

    public function testEmptyPayMethodsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('At least one pay method is required');

        new PayMethodsExtension([]);
    }

    public function testNonPayMethodItemThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PayMethodsExtension([new \stdClass()]);
    }
}

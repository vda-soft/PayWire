<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Extension\DescriptionsExtension;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class DescriptionsExtensionTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new DescriptionsExtension())->jsonSerialize());
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $extension = new DescriptionsExtension(
            additionalDescription: 'Order 12345',
            visibleDescription: 'Visible note',
            statementDescription: 'STATEMENT',
        );

        self::assertSame(
            [
                'additionalDescription' => 'Order 12345',
                'visibleDescription' => 'Visible note',
                'statementDescription' => 'STATEMENT',
            ],
            $extension->jsonSerialize()
        );
    }

    public function testJsonSerializeWrapsOnlySetFields(): void
    {
        $extension = new DescriptionsExtension(visibleDescription: 'Visible note');

        self::assertSame(['visibleDescription' => 'Visible note'], $extension->jsonSerialize());
    }

    public function testTooLongAdditionalDescriptionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DescriptionsExtension(additionalDescription: \str_repeat('a', 1025));
    }

    public function testTooLongVisibleDescriptionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DescriptionsExtension(visibleDescription: \str_repeat('a', 81));
    }

    public function testTooLongStatementDescriptionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DescriptionsExtension(statementDescription: \str_repeat('a', 23));
    }
}

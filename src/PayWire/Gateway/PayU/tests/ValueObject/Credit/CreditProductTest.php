<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditProduct;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class CreditProductTest extends TestCase
{
    public function testJsonSerializeWithAllFields(): void
    {
        $product = new CreditProduct(
            name: 'Shoes',
            unitPrice: '249.50',
            quantity: '2',
            virtual: false,
            listingDate: '2026-10-21T12:00:00',
        );

        self::assertSame(
            [
                'name' => 'Shoes',
                'unitPrice' => '249.50',
                'quantity' => '2',
                'virtual' => false,
                'listingDate' => '2026-10-21T12:00:00',
            ],
            $product->jsonSerialize()
        );
    }

    public function testJsonSerializeOmitsOptionalFields(): void
    {
        $product = new CreditProduct(name: 'Shoes', unitPrice: '249.50', quantity: '1');

        self::assertSame(
            ['name' => 'Shoes', 'unitPrice' => '249.50', 'quantity' => '1'],
            $product->jsonSerialize()
        );
    }

    public function testEmptyNameThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Product name cannot be empty');

        new CreditProduct(name: '', unitPrice: '249.50', quantity: '1');
    }

    public function testEmptyUnitPriceThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Unit price cannot be empty');

        new CreditProduct(name: 'Shoes', unitPrice: '', quantity: '1');
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\Enum\ShippingMethodType;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditProduct;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditShippingMethod;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditShoppingCart;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class CreditShoppingCartTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new CreditShoppingCart())->jsonSerialize());
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $shoppingCart = new CreditShoppingCart(
            extCustomerId: 'ext-1',
            shippingMethod: new CreditShippingMethod(type: ShippingMethodType::StorePickup),
            products: [new CreditProduct(name: 'Shoes', unitPrice: '249.50', quantity: '1')],
        );

        self::assertSame(
            [
                'extCustomerId' => 'ext-1',
                'shippingMethod' => ['type' => 'STORE_PICKUP'],
                'products' => [['name' => 'Shoes', 'unitPrice' => '249.50', 'quantity' => '1']],
            ],
            $shoppingCart->jsonSerialize()
        );
    }

    public function testNonCreditProductThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CreditShoppingCart(products: [new \stdClass()]);
    }
}

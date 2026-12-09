<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Extension\ShoppingCartsExtension;
use PayWire\Gateway\PayU\Domain\Product;
use PayWire\Gateway\PayU\Domain\ShoppingCart;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class ShoppingCartsExtensionTest extends TestCase
{
    public function testJsonSerializeWrapsInShoppingCartsKey(): void
    {
        $extension = new ShoppingCartsExtension([$this->shoppingCart()]);

        self::assertSame(
            [
                'shoppingCarts' => [
                    [
                        'extCustomerId' => 'ext-1',
                        'amount' => 24950,
                        'products' => [
                            ['name' => 'Shoes', 'unitPrice' => 24950, 'quantity' => 1],
                        ],
                    ],
                ],
            ],
            $extension->jsonSerialize()
        );
    }

    public function testEmptyShoppingCartsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('At least one shopping cart is required');

        new ShoppingCartsExtension([]);
    }

    public function testNonShoppingCartItemThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ShoppingCartsExtension([new \stdClass()]);
    }

    private function shoppingCart(): ShoppingCart
    {
        return new ShoppingCart(
            extCustomerId: 'ext-1',
            amount: 24950,
            products: [new Product(name: 'Shoes', unitPrice: 24950)],
        );
    }
}

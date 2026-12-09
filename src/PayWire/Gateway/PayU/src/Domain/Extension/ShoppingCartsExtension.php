<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use PayWire\Gateway\PayU\Domain\ShoppingCart;
use Webmozart\Assert\Assert;

final readonly class ShoppingCartsExtension implements OrderCreateRequestExtension
{
    /**
     * @param list<ShoppingCart> $shoppingCarts
     */
    public function __construct(
        public array $shoppingCarts,
    ) {
        Assert::notEmpty($shoppingCarts, 'At least one shopping cart is required');
        Assert::allIsInstanceOf($shoppingCarts, ShoppingCart::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'shoppingCarts' => \array_map(
                static fn(ShoppingCart $shoppingCart): array => $shoppingCart->jsonSerialize(),
                $this->shoppingCarts
            ),
        ];
    }
}

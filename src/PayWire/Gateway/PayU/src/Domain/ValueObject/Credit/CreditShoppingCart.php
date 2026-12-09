<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

use Webmozart\Assert\Assert;

final readonly class CreditShoppingCart implements \JsonSerializable
{
    /**
     * @param list<CreditProduct> $products
     */
    public function __construct(
        public ?string $extCustomerId = null,
        public ?CreditShippingMethod $shippingMethod = null,
        public array $products = [],
    ) {
        Assert::allIsInstanceOf($this->products, CreditProduct::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'extCustomerId' => $this->extCustomerId,
                'shippingMethod' => $this->shippingMethod?->jsonSerialize(),
                'products' => [] === $this->products ? null : \array_map(
                    static fn(CreditProduct $product): array => $product->jsonSerialize(),
                    $this->products
                ),
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

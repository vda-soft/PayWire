<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\Enum\ShippingMethodType;

final readonly class CreditShippingMethod implements \JsonSerializable
{
    public function __construct(
        public ?ShippingMethodType $type = null,
        public ?string $price = null,
        public ?CreditAddress $address = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'type' => $this->type?->value,
                'price' => $this->price,
                'address' => $this->address?->jsonSerialize(),
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

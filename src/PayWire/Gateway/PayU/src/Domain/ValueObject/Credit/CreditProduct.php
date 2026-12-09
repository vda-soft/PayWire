<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

use Webmozart\Assert\Assert;

final readonly class CreditProduct implements \JsonSerializable
{
    public function __construct(
        public string $name,
        public string $unitPrice,
        public string $quantity,
        public ?bool $virtual = null,
        public ?string $listingDate = null,
    ) {
        Assert::notEmpty($name, 'Product name cannot be empty');
        Assert::notEmpty($unitPrice, 'Unit price cannot be empty');
        Assert::notEmpty($quantity, 'Quantity cannot be empty');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'name' => $this->name,
                'unitPrice' => $this->unitPrice,
                'quantity' => $this->quantity,
                'virtual' => $this->virtual,
                'listingDate' => $this->listingDate,
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

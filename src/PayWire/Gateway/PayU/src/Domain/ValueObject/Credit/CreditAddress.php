<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

use Webmozart\Assert\Assert;

final readonly class CreditAddress implements \JsonSerializable
{
    public function __construct(
        public ?string $pointId = null,
        public ?string $street = null,
        public ?string $streetNo = null,
        public ?string $flatNo = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $countryCode = null,
    ) {
        Assert::nullOrRegex($this->countryCode, '/^[A-Z]{2}$/', 'Country code must be ISO 3166-1 alpha-2');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'pointId' => $this->pointId,
                'street' => $this->street,
                'streetNo' => $this->streetNo,
                'flatNo' => $this->flatNo,
                'postalCode' => $this->postalCode,
                'city' => $this->city,
                'countryCode' => $this->countryCode,
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

use Webmozart\Assert\Assert;

final readonly class CreditApplicant implements \JsonSerializable
{
    public function __construct(
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $language = null,
        public ?string $nin = null,
        public ?CreditAddress $address = null,
        public ?CreditAdditionalInfo $additionalInfo = null,
    ) {
        Assert::nullOrEmail($this->email, 'Applicant email must be valid');
        Assert::nullOrRegex($this->language, '/^[a-z]{2}$/', 'Language must be ISO 639-1 code (2 letters)');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'email' => $this->email,
                'phone' => $this->phone,
                'firstName' => $this->firstName,
                'lastName' => $this->lastName,
                'language' => $this->language,
                'nin' => $this->nin,
                'address' => $this->address?->jsonSerialize(),
                'additionalInfo' => $this->additionalInfo?->jsonSerialize(),
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

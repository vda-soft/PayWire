<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use Webmozart\Assert\Assert;

final readonly class PaymentTermsExtension implements OrderCreateRequestExtension
{
    public function __construct(
        public ?string $cardOnFile = null,
        public ?string $recurring = null,
    ) {
        Assert::nullOrMaxLength($this->cardOnFile, 255, 'Card on file cannot exceed 255 characters');
        Assert::nullOrMaxLength($this->recurring, 255, 'Recurring cannot exceed 255 characters');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'cardOnFile' => $this->cardOnFile,
                'recurring' => $this->recurring,
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use Webmozart\Assert\Assert;

final readonly class DonationExtension implements OrderCreateRequestExtension
{
    public function __construct(
        public ?int $amount = null,
        public ?string $organizationId = null,
    ) {
        Assert::nullOrGreaterThan($this->amount, -1, 'Amount cannot be negative');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = \array_filter(
            [
                'amount' => $this->amount,
                'organizationId' => $this->organizationId,
            ],
            static fn(mixed $value): bool => null !== $value
        );

        return [] === $data ? [] : ['donation' => $data];
    }
}

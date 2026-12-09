<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use Webmozart\Assert\Assert;

final readonly class DescriptionsExtension implements OrderCreateRequestExtension
{
    public function __construct(
        public ?string $additionalDescription = null,
        public ?string $visibleDescription = null,
        public ?string $statementDescription = null,
    ) {
        Assert::nullOrMaxLength($this->additionalDescription, 1024);
        Assert::nullOrMaxLength($this->visibleDescription, 80);
        Assert::nullOrMaxLength($this->statementDescription, 22);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'additionalDescription' => $this->additionalDescription,
                'visibleDescription' => $this->visibleDescription,
                'statementDescription' => $this->statementDescription,
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

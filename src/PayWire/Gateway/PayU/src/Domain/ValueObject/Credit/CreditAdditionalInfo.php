<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

final readonly class CreditAdditionalInfo implements \JsonSerializable
{
    public function __construct(
        public ?string $hasSuccessfullyFinishedOrderInShop = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            ['hasSuccessfullyFinishedOrderInShop' => $this->hasSuccessfullyFinishedOrderInShop],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditApplicant;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditShoppingCart;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\KlarnaAttachment;
use Webmozart\Assert\Assert;

final readonly class CreditExtension implements OrderCreateRequestExtension
{
    /**
     * @param list<CreditShoppingCart> $shoppingCarts
     */
    public function __construct(
        public array $shoppingCarts = [],
        public ?CreditApplicant $applicant = null,
        public ?KlarnaAttachment $klarnaAttachment = null,
    ) {
        Assert::allIsInstanceOf($this->shoppingCarts, CreditShoppingCart::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = \array_filter(
            [
                'shoppingCarts' => [] === $this->shoppingCarts ? null : \array_map(
                    static fn(CreditShoppingCart $shoppingCart): array => $shoppingCart->jsonSerialize(),
                    $this->shoppingCarts
                ),
                'applicant' => $this->applicant?->jsonSerialize(),
                'klarnaAttachment' => $this->klarnaAttachment?->jsonSerialize(),
            ],
            static fn(mixed $value): bool => null !== $value
        );

        return [] === $data ? [] : ['credit' => $data];
    }
}

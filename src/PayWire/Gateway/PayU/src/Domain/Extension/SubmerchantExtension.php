<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use Webmozart\Assert\Assert;

final readonly class SubmerchantExtension implements OrderCreateRequestExtension
{
    public function __construct(
        public string $id,
    ) {
        Assert::notEmpty($id, 'Submerchant ID cannot be empty');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['submerchant' => ['id' => $this->id]];
    }
}

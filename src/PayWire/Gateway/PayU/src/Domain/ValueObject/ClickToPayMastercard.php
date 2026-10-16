<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject;

use Webmozart\Assert\Assert;

final readonly class ClickToPayMastercard implements ClickToPay
{
    public function __construct(
        public string $srcCorrelationId,
        public string $srcDigitalCardId,
    ) {
        Assert::stringNotEmpty($this->srcCorrelationId);
        Assert::stringNotEmpty($this->srcDigitalCardId);
    }

    public function key(): string
    {
        return 'mastercard';
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return [
            'srcCorrelationId' => $this->srcCorrelationId,
            'srcDigitalCardId' => $this->srcDigitalCardId,
        ];
    }
}

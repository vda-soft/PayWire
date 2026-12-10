<?php

declare(strict_types=1);

namespace PayWire\Core\Domain\Payment;

use Webmozart\Assert\Assert;

final readonly class CustomerIp implements \JsonSerializable, \Stringable
{
    public function __construct(
        public string $value,
    ) {
        Assert::ip($value, 'Invalid IP address');
        Assert::notSame($value, '0.0.0.0', 'Invalid IP address');
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * @return array{value: string}
     */
    public function jsonSerialize(): array
    {
        return ['value' => $this->value];
    }
}

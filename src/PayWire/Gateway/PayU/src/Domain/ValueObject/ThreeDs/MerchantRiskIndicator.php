<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\ThreeDs;

use PayWire\Gateway\PayU\Domain\Enum\OrderType;
use PayWire\Gateway\PayU\Domain\Enum\ShipIndicator;
use Webmozart\Assert\Assert;
use Webmozart\Assert\InvalidArgumentException;

final readonly class MerchantRiskIndicator implements \JsonSerializable
{
    public function __construct(
        public OrderType $orderType,
        public ShipIndicator $shipIndicator,
        public bool $preOrdered = false,
        public ?string $preOrderedDate = null,
        public ?string $deliveryTimeFrame = null,
        public bool $reordered = false,
        public ?MerchantFunds $merchantFunds = null,
    ) {
        Assert::nullOrStringNotEmpty($this->preOrderedDate);
        Assert::nullOrStringNotEmpty($this->deliveryTimeFrame);

        if ($this->preOrdered && null === $this->preOrderedDate) {
            throw new InvalidArgumentException('preOrderedDate is required when preOrdered is true');
        }
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return \array_filter(
            [
                'orderType' => $this->orderType->value,
                'shipIndicator' => $this->shipIndicator->value,
                'preOrdered' => $this->preOrdered,
                'preOrderedDate' => $this->preOrderedDate,
                'deliveryTimeFrame' => $this->deliveryTimeFrame,
                'reordered' => $this->reordered,
                'merchantFunds' => $this->merchantFunds?->jsonSerialize(),
            ],
            static fn(mixed $value): bool => null !== $value
        );
    }
}

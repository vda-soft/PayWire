<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use PayWire\Gateway\PayU\Domain\PayMethod;
use Webmozart\Assert\Assert;

final readonly class PayMethodsExtension implements OrderCreateRequestExtension
{
    /**
     * @param list<PayMethod> $payMethods
     */
    public function __construct(
        public array $payMethods,
    ) {
        Assert::notEmpty($payMethods, 'At least one pay method is required');
        Assert::allIsInstanceOf($payMethods, PayMethod::class);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'payMethods' => [
                'payMethod' => \array_map(
                    static fn(PayMethod $payMethod): array => $payMethod->jsonSerialize(),
                    $this->payMethods
                ),
            ],
        ];
    }
}

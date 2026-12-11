<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain;

use PayWire\Core\Domain\Shared\SubmitRequest as CoreSubmitRequest;
use PayWire\Gateway\PayU\Domain\ValueObject\Settings;
use Webmozart\Assert\Assert;

final class OrderCreateRequest implements CoreSubmitRequest
{
    /**
     * @param list<Product> $products
     * @param array<class-string<OrderCreateRequestExtension>, OrderCreateRequestExtension> $extensions
     */
    public function __construct(
        public string $customerIp,
        public string $merchantPosId,
        public string $description,
        public string $currencyCode,
        public int $totalAmount,
        public Buyer $buyer,
        /** @var list<Product> */
        public array $products = [],
        public ?string $extOrderId = null,
        public ?string $notifyUrl = null,
        public ?string $continueUrl = null,
        public ?int $validityTime = null,
        public ?Settings $settings = null,
        public array $extensions = [],
    ) {
        Assert::notEmpty($customerIp, 'Customer IP cannot be empty');
        Assert::notEmpty($merchantPosId, 'Merchant POS ID cannot be empty');
        Assert::notEmpty($description, 'Description cannot be empty');
        Assert::notEmpty($currencyCode, 'Currency code cannot be empty');
        Assert::greaterThan($totalAmount, 0, 'Total amount must be positive');
        Assert::notEmpty($products, 'At least one product is required');
    }

    public function with(OrderCreateRequestExtension ...$extensions): void
    {
        foreach ($extensions as $extension) {
            $this->extensions[$extension::class] = $extension;
        }
    }

    /** @return array<int|string, mixed> */
    public function jsonSerialize(): array
    {
        $data = [
            'customerIp' => $this->customerIp,
            'merchantPosId' => $this->merchantPosId,
            'description' => $this->description,
            'currencyCode' => $this->currencyCode,
            'totalAmount' => (string) $this->totalAmount,
            'buyer' => $this->buyer->jsonSerialize(),
            'products' => \array_map(static fn(Product $p) => $p->jsonSerialize(), $this->products),
            'notifyUrl' => $this->notifyUrl,
            'continueUrl' => $this->continueUrl,
            'extOrderId' => $this->extOrderId,
            'validityTime' => null !== $this->validityTime ? (string) $this->validityTime : null,
            'settings' => $this->settings?->jsonSerialize(),
        ];

        foreach ($this->extensions as $extension) {
            /** @var array<string, mixed> $fragment */
            $fragment = $extension->jsonSerialize();
            foreach ($fragment as $key => $value) {
                $data[$key] = $value;
            }
        }

        return \array_filter($data, static fn(mixed $v): bool => null !== $v);
    }
}

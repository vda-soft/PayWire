<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain;

use PayWire\Gateway\PayU\Domain\Buyer;
use PayWire\Gateway\PayU\Domain\Extension\CreditExtension;
use PayWire\Gateway\PayU\Domain\Extension\DescriptionsExtension;
use PayWire\Gateway\PayU\Domain\Extension\DonationExtension;
use PayWire\Gateway\PayU\Domain\Extension\MCPDataExtension;
use PayWire\Gateway\PayU\Domain\Extension\PaymentTermsExtension;
use PayWire\Gateway\PayU\Domain\Extension\PayMethodsExtension;
use PayWire\Gateway\PayU\Domain\Extension\ShoppingCartsExtension;
use PayWire\Gateway\PayU\Domain\Extension\SubmerchantExtension;
use PayWire\Gateway\PayU\Domain\Extension\ThreeDsExtension;
use PayWire\Gateway\PayU\Domain\OrderCreateRequest;
use PayWire\Gateway\PayU\Domain\PayMethod;
use PayWire\Gateway\PayU\Domain\Product;
use PayWire\Gateway\PayU\Domain\ShoppingCart;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderCreateRequestTest extends TestCase
{
    public static function baseRequestData(): array
    {
        return [
            'customerIp' => '147.135.116.156',
            'merchantPosId' => '300746',
            'description' => 'Test order',
            'currencyCode' => 'PLN',
            'totalAmount' => 3200,
            'buyer' => new Buyer('jan.kowalski@example.com'),
            'products' => [
                new Product(name: 'Widget', unitPrice: 3200, quantity: 1),
            ],
        ];
    }

    public static function extensionProvider(): iterable
    {
        yield 'descriptions' => [
            new DescriptionsExtension(additionalDescription: 'Extra desc'),
            ['additionalDescription' => 'Extra desc'],
        ];
        yield 'three-ds' => [
            new ThreeDsExtension(deviceFingerprint: 'fp-abc123'),
            ['deviceFingerprint' => 'fp-abc123'],
        ];
        yield 'payment-terms' => [
            new PaymentTermsExtension(cardOnFile: 'cof-123', recurring: 'recurring-1'),
            ['cardOnFile' => 'cof-123', 'recurring' => 'recurring-1'],
        ];
        yield 'submerchant' => [
            new SubmerchantExtension(id: 'sub-123'),
            ['submerchant' => ['id' => 'sub-123']],
        ];
        yield 'pay-methods' => [
            new PayMethodsExtension([PayMethod::blikRedirect()]),
            ['payMethods' => ['payMethod' => [['type' => 'PBL', 'value' => 'blik']]]],
        ];
        yield 'shopping-carts' => [
            new ShoppingCartsExtension(
                [
                    new ShoppingCart(
                        amount: 3200,
                        products: [new Product(name: 'Widget', unitPrice: 3200, quantity: 1)],
                    ),
                ]
            ),
            ['shoppingCarts' => [['amount' => 3200, 'products' => [['name' => 'Widget', 'unitPrice' => 3200, 'quantity' => 1]]]]],
        ];
        yield 'credit' => [
            new CreditExtension(),
            [],
        ];
        yield 'donation' => [
            new DonationExtension(amount: 100),
            ['donation' => ['amount' => 100]],
        ];
        yield 'mcp-data' => [
            new MCPDataExtension(
                mcpCurrency: 'PLN',
                mcpAmount: '100.00',
                mcpRate: '4.00',
                mcpFxTableId: 'table-1',
                mcpPartnerId: 'partner-1',
            ),
            [
                'mcpData' => [
                    'mcpCurrency' => 'PLN',
                    'mcpAmount' => '100.00',
                    'mcpRate' => '4.00',
                    'mcpFxTableId' => 'table-1',
                    'mcpPartnerId' => 'partner-1',
                ],
            ],
        ];
    }

    public static function validationProvider(): iterable
    {
        yield 'empty customer ip' => [
            ['customerIp' => ''],
            'Customer IP cannot be empty',
        ];
        yield 'empty merchant pos id' => [
            ['merchantPosId' => ''],
            'Merchant POS ID cannot be empty',
        ];
        yield 'empty description' => [
            ['description' => ''],
            'Description cannot be empty',
        ];
        yield 'empty currency code' => [
            ['currencyCode' => ''],
            'Currency code cannot be empty',
        ];
        yield 'non-positive total amount' => [
            ['totalAmount' => 0],
            'Total amount must be positive',
        ];
        yield 'negative total amount' => [
            ['totalAmount' => -100],
            'Total amount must be positive',
        ];
        yield 'no products' => [
            ['products' => []],
            'At least one product is required',
        ];
    }

    public function testJsonSerializeProducesMinimalPayUPayload(): void
    {
        $request = self::createRequest();
        self::assertSame(
            [
                'customerIp' => '147.135.116.156',
                'merchantPosId' => '300746',
                'description' => 'Test order',
                'currencyCode' => 'PLN',
                'totalAmount' => '3200',
                'buyer' => ['email' => 'jan.kowalski@example.com', 'language' => 'pl'],
                'products' => [
                    ['name' => 'Widget', 'unitPrice' => 3200, 'quantity' => 1],
                ],
            ],
            $request->jsonSerialize()
        );
    }

    public function testJsonSerializeOmitsNullValues(): void
    {
        $request = self::createRequest(
            [
                'extOrderId' => 'ext-123',
                'notifyUrl' => 'https://example.com/notify',
                'continueUrl' => 'https://example.com/continue',
                'validityTime' => 3600,
            ]
        );
        $serialized = $request->jsonSerialize();
        self::assertSame('ext-123', $serialized['extOrderId']);
        self::assertSame('https://example.com/notify', $serialized['notifyUrl']);
        self::assertSame('https://example.com/continue', $serialized['continueUrl']);
        self::assertSame('3600', $serialized['validityTime']);
        self::assertArrayNotHasKey('cardOnFile', $serialized);
        self::assertArrayNotHasKey('recurring', $serialized);
        self::assertArrayNotHasKey('settings', $serialized);
    }

    #[DataProvider('extensionProvider')]
    public function testSingleExtensionSerializesIntoPayload(object $extension, array $expectedFragment): void
    {
        $request = self::createRequest();
        $request->with($extension);
        $serialized = $request->jsonSerialize();

        self::assertIsArray($serialized);

        foreach ($expectedFragment as $key => $value) {
            self::assertSame($value, $serialized[$key]);
        }
    }

    public function testWithOverridesDuplicateExtensionByClass(): void
    {
        $request = self::createRequest();
        $request->with(
            new DescriptionsExtension(additionalDescription: 'First'),
            new DescriptionsExtension(additionalDescription: 'Second'),
        );
        self::assertSame('Second', $request->jsonSerialize()['additionalDescription']);
    }

    public function testMultipleExtensionsAreMergedIntoPayload(): void
    {
        $request = self::createRequest();
        $request->with(
            new DescriptionsExtension(additionalDescription: 'Extra desc'),
            new ThreeDsExtension(deviceFingerprint: 'fp-abc123'),
            new SubmerchantExtension(id: 'sub-123'),
        );
        $serialized = $request->jsonSerialize();
        self::assertSame('Extra desc', $serialized['additionalDescription']);
        self::assertSame('fp-abc123', $serialized['deviceFingerprint']);
        self::assertSame(['id' => 'sub-123'], $serialized['submerchant']);
    }

    public function testWithAcceptsSpreadOfExtensionArray(): void
    {
        $request = self::createRequest();
        $extensions = [
            new DescriptionsExtension(visibleDescription: 'Visible'),
            new DonationExtension(amount: 100),
        ];
        $request->with(...$extensions);
        $serialized = $request->jsonSerialize();
        self::assertSame('Visible', $serialized['visibleDescription']);
        self::assertSame(['amount' => 100], $serialized['donation']);
    }

    public function testFullPayloadWithAllExtensions(): void
    {
        $request = self::createRequest(
            [
                'extOrderId' => 'ext-42',
                'notifyUrl' => 'https://example.com/notify',
                'continueUrl' => 'https://example.com/continue',
            ]
        );
        $request->with(
            new DescriptionsExtension(additionalDescription: 'Extra desc'),
            new ThreeDsExtension(deviceFingerprint: 'fp-abc123'),
            new SubmerchantExtension(id: 'sub-123'),
        );
        $serialized = $request->jsonSerialize();
        self::assertSame('Extra desc', $serialized['additionalDescription']);
        self::assertSame('fp-abc123', $serialized['deviceFingerprint']);
        self::assertSame(['id' => 'sub-123'], $serialized['submerchant']);
        self::assertSame('ext-42', $serialized['extOrderId']);
        self::assertSame('https://example.com/notify', $serialized['notifyUrl']);
        self::assertSame('https://example.com/continue', $serialized['continueUrl']);
    }

    #[DataProvider('validationProvider')]
    public function testConstructorRejectsInvalidInput(array $overrides, string $expectedMessage): void
    {
        $this->expectExceptionMessageIs($expectedMessage);
        self::createRequest($overrides);
    }

    private static function createRequest(array $overrides = []): OrderCreateRequest
    {
        $data = \array_merge(self::baseRequestData(), $overrides);

        return new OrderCreateRequest(...$data);
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Enum\ShippingMethodType;
use PayWire\Gateway\PayU\Domain\Extension\CreditExtension;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAdditionalInfo;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAddress;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditApplicant;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditProduct;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditShippingMethod;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditShoppingCart;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\KlarnaAttachment;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class CreditExtensionTest extends TestCase
{
    public function testJsonSerializeOmitsEmptyCredit(): void
    {
        self::assertSame([], (new CreditExtension())->jsonSerialize());
    }

    public function testJsonSerializeWithFullStructure(): void
    {
        $extension = new CreditExtension(
            shoppingCarts: [
                new CreditShoppingCart(
                    extCustomerId: 'ext-1',
                    shippingMethod: new CreditShippingMethod(
                        type: ShippingMethodType::Courier,
                        price: '10.00',
                        address: new CreditAddress(
                            street: 'Marszalkowska',
                            streetNo: '1',
                            city: 'Warsaw',
                            countryCode: 'PL',
                        ),
                    ),
                    products: [
                        new CreditProduct(name: 'Shoes', unitPrice: '249.50', quantity: '1'),
                    ],
                ),
            ],
            applicant: new CreditApplicant(
                email: 'applicant@example.com',
                firstName: 'Jan',
                lastName: 'Kowalski',
                language: 'pl',
                address: new CreditAddress(street: 'Marszalkowska', city: 'Warsaw', countryCode: 'PL'),
                additionalInfo: new CreditAdditionalInfo(hasSuccessfullyFinishedOrderInShop: 'YES'),
            ),
            klarnaAttachment: new KlarnaAttachment(contentType: 'application/pdf', body: 'base64body'),
        );

        self::assertSame(
            [
                'credit' => [
                    'shoppingCarts' => [
                        [
                            'extCustomerId' => 'ext-1',
                            'shippingMethod' => [
                                'type' => 'COURIER',
                                'price' => '10.00',
                                'address' => [
                                    'street' => 'Marszalkowska',
                                    'streetNo' => '1',
                                    'city' => 'Warsaw',
                                    'countryCode' => 'PL',
                                ],
                            ],
                            'products' => [
                                ['name' => 'Shoes', 'unitPrice' => '249.50', 'quantity' => '1'],
                            ],
                        ],
                    ],
                    'applicant' => [
                        'email' => 'applicant@example.com',
                        'firstName' => 'Jan',
                        'lastName' => 'Kowalski',
                        'language' => 'pl',
                        'address' => [
                            'street' => 'Marszalkowska',
                            'city' => 'Warsaw',
                            'countryCode' => 'PL',
                        ],
                        'additionalInfo' => ['hasSuccessfullyFinishedOrderInShop' => 'YES'],
                    ],
                    'klarnaAttachment' => [
                        'content_type' => 'application/pdf',
                        'body' => 'base64body',
                    ],
                ],
            ],
            $extension->jsonSerialize()
        );
    }

    public function testJsonSerializeWithApplicantOnly(): void
    {
        $extension = new CreditExtension(applicant: new CreditApplicant(email: 'applicant@example.com'));

        self::assertSame(
            ['credit' => ['applicant' => ['email' => 'applicant@example.com']]],
            $extension->jsonSerialize()
        );
    }

    public function testNonCreditShoppingCartThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CreditExtension(shoppingCarts: [new \stdClass()]);
    }
}

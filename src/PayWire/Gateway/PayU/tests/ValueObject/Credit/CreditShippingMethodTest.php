<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\Enum\ShippingMethodType;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAddress;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditShippingMethod;
use PHPUnit\Framework\TestCase;

final class CreditShippingMethodTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new CreditShippingMethod())->jsonSerialize());
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $shippingMethod = new CreditShippingMethod(
            type: ShippingMethodType::ParcelLocker,
            price: '10.00',
            address: new CreditAddress(street: 'Marszalkowska', city: 'Warsaw', countryCode: 'PL'),
        );

        self::assertSame(
            [
                'type' => 'PARCEL_LOCKER',
                'price' => '10.00',
                'address' => ['street' => 'Marszalkowska', 'city' => 'Warsaw', 'countryCode' => 'PL'],
            ],
            $shippingMethod->jsonSerialize()
        );
    }
}

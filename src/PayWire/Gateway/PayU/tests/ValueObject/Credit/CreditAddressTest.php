<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAddress;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class CreditAddressTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new CreditAddress())->jsonSerialize());
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $address = new CreditAddress(
            pointId: 'POI-1',
            street: 'Marszalkowska',
            streetNo: '1',
            flatNo: '2',
            postalCode: '00-001',
            city: 'Warsaw',
            countryCode: 'PL',
        );

        self::assertSame(
            [
                'pointId' => 'POI-1',
                'street' => 'Marszalkowska',
                'streetNo' => '1',
                'flatNo' => '2',
                'postalCode' => '00-001',
                'city' => 'Warsaw',
                'countryCode' => 'PL',
            ],
            $address->jsonSerialize()
        );
    }

    public function testInvalidCountryCodeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Country code must be ISO 3166-1 alpha-2');

        new CreditAddress(countryCode: 'pol');
    }
}

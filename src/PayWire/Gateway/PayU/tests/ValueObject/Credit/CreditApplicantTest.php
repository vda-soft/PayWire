<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAdditionalInfo;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAddress;
use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditApplicant;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class CreditApplicantTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new CreditApplicant())->jsonSerialize());
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $applicant = new CreditApplicant(
            email: 'applicant@example.com',
            phone: '123456789',
            firstName: 'Jan',
            lastName: 'Kowalski',
            language: 'pl',
            nin: '1234567890',
            address: new CreditAddress(street: 'Marszalkowska', city: 'Warsaw', countryCode: 'PL'),
            additionalInfo: new CreditAdditionalInfo(hasSuccessfullyFinishedOrderInShop: 'YES'),
        );

        self::assertSame(
            [
                'email' => 'applicant@example.com',
                'phone' => '123456789',
                'firstName' => 'Jan',
                'lastName' => 'Kowalski',
                'language' => 'pl',
                'nin' => '1234567890',
                'address' => ['street' => 'Marszalkowska', 'city' => 'Warsaw', 'countryCode' => 'PL'],
                'additionalInfo' => ['hasSuccessfullyFinishedOrderInShop' => 'YES'],
            ],
            $applicant->jsonSerialize()
        );
    }

    public function testInvalidEmailThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Applicant email must be valid');

        new CreditApplicant(email: 'not-an-email');
    }

    public function testInvalidLanguageThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Language must be ISO 639-1 code (2 letters)');

        new CreditApplicant(language: 'pol');
    }
}

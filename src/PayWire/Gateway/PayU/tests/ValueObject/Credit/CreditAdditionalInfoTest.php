<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\ValueObject\Credit\CreditAdditionalInfo;
use PHPUnit\Framework\TestCase;

final class CreditAdditionalInfoTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new CreditAdditionalInfo())->jsonSerialize());
    }

    public function testJsonSerializeWithField(): void
    {
        $additionalInfo = new CreditAdditionalInfo(hasSuccessfullyFinishedOrderInShop: 'YES');

        self::assertSame(
            ['hasSuccessfullyFinishedOrderInShop' => 'YES'],
            $additionalInfo->jsonSerialize()
        );
    }
}

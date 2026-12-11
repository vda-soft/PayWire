<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Enum\ChallengeRequested;
use PayWire\Gateway\PayU\Domain\Extension\ThreeDsExtension;
use PayWire\Gateway\PayU\Domain\ValueObject\ThreeDs\Browser;
use PayWire\Gateway\PayU\Domain\ValueObject\ThreeDs\RiskData;
use PayWire\Gateway\PayU\Domain\ValueObject\ThreeDs\ThreeDsAuthentication;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class ThreeDsExtensionTest extends TestCase
{
    public function testJsonSerializeOmitsNullFields(): void
    {
        self::assertSame([], (new ThreeDsExtension())->jsonSerialize());
    }

    public function testJsonSerializeWithDeviceFingerprintOnly(): void
    {
        self::assertSame(['deviceFingerprint' => 'fp-abc123'], (new ThreeDsExtension(deviceFingerprint: 'fp-abc123'))->jsonSerialize());
    }

    public function testTooLongDeviceFingerprintThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ThreeDsExtension(deviceFingerprint: \str_repeat('a', 256));
    }

    public function testJsonSerializeWithAllFields(): void
    {
        $extension = new ThreeDsExtension(
            threeDsAuthentication: new ThreeDsAuthentication(
                challengeRequested: ChallengeRequested::Yes,
            ),
            riskData: new RiskData(browser: $this->browser()),
        );

        self::assertSame(
            [
                'threeDsAuthentication' => ['challengeRequested' => 'YES'],
                'riskData' => [
                    'browser' => [
                        'acceptHeaders' => 'text/html',
                        'requestIP' => '147.135.116.156',
                        'screenWidth' => '1920',
                        'javaEnabled' => true,
                        'timezoneOffset' => '-120',
                        'screenHeight' => '1080',
                        'userAgent' => 'Mozilla/5.0',
                        'colorDepth' => '24',
                        'language' => 'pl-PL',
                    ],
                ],
            ],
            $extension->jsonSerialize()
        );
    }

    private function browser(): Browser
    {
        return new Browser(
            acceptHeaders: 'text/html',
            requestIP: '147.135.116.156',
            screenWidth: 1920,
            javaEnabled: true,
            timezoneOffset: -120,
            screenHeight: 1080,
            userAgent: 'Mozilla/5.0',
            colorDepth: 24,
            language: 'pl-PL',
        );
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\ValueObject\Credit;

use PayWire\Gateway\PayU\Domain\ValueObject\Credit\KlarnaAttachment;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class KlarnaAttachmentTest extends TestCase
{
    public function testJsonSerializeUsesSnakeCaseContentTypeKey(): void
    {
        $attachment = new KlarnaAttachment(contentType: 'application/pdf', body: 'base64body');

        self::assertSame(
            ['content_type' => 'application/pdf', 'body' => 'base64body'],
            $attachment->jsonSerialize()
        );
    }

    public function testEmptyContentTypeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Content type cannot be empty');

        new KlarnaAttachment(contentType: '', body: 'base64body');
    }

    public function testEmptyBodyThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Body cannot be empty');

        new KlarnaAttachment(contentType: 'application/pdf', body: '');
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\ValueObject\Credit;

use Webmozart\Assert\Assert;

final readonly class KlarnaAttachment implements \JsonSerializable
{
    public function __construct(
        public string $contentType,
        public string $body,
    ) {
        Assert::notEmpty($contentType, 'Content type cannot be empty');
        Assert::notEmpty($body, 'Body cannot be empty');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'content_type' => $this->contentType,
            'body' => $this->body,
        ];
    }
}

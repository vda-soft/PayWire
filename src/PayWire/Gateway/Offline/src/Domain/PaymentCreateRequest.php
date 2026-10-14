<?php

declare(strict_types=1);

namespace PayWire\Gateway\Offline\Domain;

use PayWire\Core\Domain\Shared\SubmitRequest as CoreSubmitRequest;

final class PaymentCreateRequest implements CoreSubmitRequest
{
    /** @return array<int|string, mixed> */
    public function jsonSerialize(): array
    {
        return [];
    }
}

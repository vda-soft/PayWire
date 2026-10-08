<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU;

use PayWire\Core\Domain\Payment\Payment;
use PayWire\Core\Domain\Shared\Gateway;
use PayWire\Core\Domain\Shared\SubmissionResult;
use PayWire\Core\Domain\Shared\SubmitRequest as CoreSubmitRequest;
use PayWire\Gateway\PayU\Domain\SubmitRequest;

final class PayUGateway implements Gateway
{
    public function prepareSubmitRequest(Payment $payment): SubmitRequest
    {
        return new SubmitRequest();
    }

    /** @param SubmitRequest $submitRequest */
    public function submit(Payment $payment, CoreSubmitRequest $submitRequest): SubmissionResult
    {
        // TODO not implemented
        return new SubmissionResult('TODO', []);
    }
}

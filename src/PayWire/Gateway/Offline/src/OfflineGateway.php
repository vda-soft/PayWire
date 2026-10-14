<?php

declare(strict_types=1);

namespace PayWire\Gateway\Offline;

use PayWire\Core\Domain\Payment\Payment;
use PayWire\Core\Domain\Shared\Gateway;
use PayWire\Core\Domain\Shared\SubmissionResult;
use PayWire\Core\Domain\Shared\SubmitRequest as CoreSubmitRequest;
use PayWire\Gateway\Offline\Domain\PaymentCreateRequest;

final class OfflineGateway implements Gateway
{
    private const string EXTERNAL_ID_PREFIX = 'offline-';

    public function prepareSubmitRequest(Payment $payment): PaymentCreateRequest
    {
        return new PaymentCreateRequest();
    }

    /** @param PaymentCreateRequest $submitRequest */
    public function submit(Payment $payment, CoreSubmitRequest $submitRequest): SubmissionResult
    {
        return new SubmissionResult(self::EXTERNAL_ID_PREFIX . $payment->paymentId->toBase58(), []);
    }
}

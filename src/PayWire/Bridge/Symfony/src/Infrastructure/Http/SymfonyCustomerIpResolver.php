<?php

declare(strict_types=1);

namespace PayWire\Bridge\Symfony\Infrastructure\Http;

use PayWire\Core\Domain\Payment\CustomerIp;
use PayWire\Core\Domain\Payment\CustomerIpNotResolvable;
use PayWire\Core\Domain\Payment\CustomerIpResolver;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class SymfonyCustomerIpResolver implements CustomerIpResolver
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function resolve(): CustomerIp
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            throw new CustomerIpNotResolvable('no active HTTP request');
        }

        $ip = $request->getClientIp();

        if (null === $ip || '' === $ip) {
            throw new CustomerIpNotResolvable('active HTTP request carries no client IP');
        }

        return new CustomerIp($ip);
    }
}

<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Extension;

use PayWire\Gateway\PayU\Domain\OrderCreateRequestExtension;
use Webmozart\Assert\Assert;

final readonly class MCPDataExtension implements OrderCreateRequestExtension
{
    public function __construct(
        public string $mcpCurrency,
        public string $mcpAmount,
        public string $mcpRate,
        public string $mcpFxTableId,
        public string $mcpPartnerId,
    ) {
        Assert::notEmpty($mcpCurrency, 'MCP currency cannot be empty');
        Assert::notEmpty($mcpAmount, 'MCP amount cannot be empty');
        Assert::notEmpty($mcpRate, 'MCP rate cannot be empty');
        Assert::notEmpty($mcpFxTableId, 'MCP FX table ID cannot be empty');
        Assert::notEmpty($mcpPartnerId, 'MCP partner ID cannot be empty');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'mcpData' => [
                'mcpCurrency' => $this->mcpCurrency,
                'mcpAmount' => $this->mcpAmount,
                'mcpRate' => $this->mcpRate,
                'mcpFxTableId' => $this->mcpFxTableId,
                'mcpPartnerId' => $this->mcpPartnerId,
            ],
        ];
    }
}

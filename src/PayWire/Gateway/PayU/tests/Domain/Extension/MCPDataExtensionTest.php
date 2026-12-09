<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Tests\Domain\Extension;

use PayWire\Gateway\PayU\Domain\Extension\MCPDataExtension;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class MCPDataExtensionTest extends TestCase
{
    public function testJsonSerializeWrapsInMcpDataKey(): void
    {
        $extension = new MCPDataExtension(
            mcpCurrency: 'PLN',
            mcpAmount: '100.00',
            mcpRate: '4.1234',
            mcpFxTableId: '1',
            mcpPartnerId: 'partner-1',
        );

        self::assertSame(
            [
                'mcpData' => [
                    'mcpCurrency' => 'PLN',
                    'mcpAmount' => '100.00',
                    'mcpRate' => '4.1234',
                    'mcpFxTableId' => '1',
                    'mcpPartnerId' => 'partner-1',
                ],
            ],
            $extension->jsonSerialize()
        );
    }

    public function testEmptyMcpCurrencyThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('MCP currency cannot be empty');

        new MCPDataExtension(
            mcpCurrency: '',
            mcpAmount: '100.00',
            mcpRate: '4.1234',
            mcpFxTableId: '1',
            mcpPartnerId: 'partner-1',
        );
    }

    public function testEmptyMcpPartnerIdThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('MCP partner ID cannot be empty');

        new MCPDataExtension(
            mcpCurrency: 'PLN',
            mcpAmount: '100.00',
            mcpRate: '4.1234',
            mcpFxTableId: '1',
            mcpPartnerId: '',
        );
    }
}

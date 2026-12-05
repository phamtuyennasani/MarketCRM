<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Support\Commands\CommandContext;
use PHPUnit\Framework\TestCase;
use Tests\Support\Legacy\LegacySaleReturnFinancialBridge;

final class LegacySaleReturnFinancialBridgeTest extends TestCase
{
    public function test_stock_only_legacy_bridge_accepts_current_optional_contract_arguments_without_financial_writes(): void
    {
        $bridge = new LegacySaleReturnFinancialBridge;
        $this->assertInstanceOf(SaleReturnFinancialBridge::class, $bridge);
        $actor = new User;
        $siteId = '00000000-0000-4000-8000-000000000001';
        $command = new CommandContext('00000000-0000-4000-8000-000000000002', 'sales.return.receive', 'legacy-contract', $siteId);

        $this->assertNull($bridge->prepare($actor, $siteId, 'shift', 'sale', 'RETURN',
            connection: 'mysql_report', expectedAccountVersion: 2));
        $this->assertNull($bridge->register($actor, new Shift, 'RETURN', 'return', 'Imported stock-only history.',
            $command, recipientReference: 'Imported recipient'));
    }
}

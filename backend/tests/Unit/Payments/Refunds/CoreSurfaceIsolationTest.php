<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Refunds;

use App\Modules\Payments\NullSaleReturnFinancialBridge;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class CoreSurfaceIsolationTest extends TestCase
{
    public function test_real_core_boot_has_no_refund_routes_notifications_or_financial_queries_even_on_direct_query_calls(): void
    {
        $process = new Process([PHP_BINARY, 'tests/Support/Payments/CoreRefundSurfaceFixture.php'], dirname(__DIR__, 4),
            ['CRM_SCHEMA_PROFILE' => 'core', 'CRM_PAYMENTS_ENABLED' => 'false'], timeout: 30);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('core', $result['profile']);
        $this->assertSame([], $result['routes']);
        $this->assertSame([], $result['queries']);
        $this->assertSame(array_fill(0, 7, 'PAYMENTS_MODULE_UNAVAILABLE'), $result['codes']);
        $this->assertSame(NullSaleReturnFinancialBridge::class, $result['bridge']);
        $this->assertFalse($result['finance_category']);
        $this->assertSame([false, false, false], $result['notifications']);
    }
}

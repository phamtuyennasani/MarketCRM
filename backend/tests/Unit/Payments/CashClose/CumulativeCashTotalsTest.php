<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\CashClose;

use App\Modules\Payments\CashClose\Data\CashCountData;
use App\Modules\Payments\CashClose\Math\CashCountCalculator;
use PHPUnit\Framework\TestCase;

final class CumulativeCashTotalsTest extends TestCase
{
    public function test_multiple_funding_remittance_cycles_keep_wide_totals_and_bounded_stored_expected(): void
    {
        $plan = (new CashCountCalculator)->calculate(CashCountData::from([
            'opening_amount' => '0', 'retained_receipts_amount' => '0', 'funding_amount' => '199999999999999999998',
            'actual_payout_amount' => '0', 'actual_remittance_amount' => '99999999999999999999',
            'applied_same_origin_correction_delta' => '0', 'counted_amount' => '99999999999999999999',
        ]));
        $this->assertSame('99999999999999999999', $plan['expected_amount']);
        $this->assertSame('0', $plan['difference_amount']);
        $this->assertSame(['0', '0'], [$plan['cash_delta'], $plan['debt_delta']]);
    }
}

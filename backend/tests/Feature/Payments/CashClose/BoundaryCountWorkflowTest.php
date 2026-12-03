<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Modules\Cash\Actions\FundCashSession;

final class BoundaryCountWorkflowTest extends CashMovementCommandTestCase
{
    public function test_real_repeated_funding_and_remittance_allow_cumulative_totals_above_storage_bound(): void
    {
        $this->prepareCheckout();
        $maximum = '99999999999999999999';
        $first = $this->confirmedSource($maximum, 'boundary-source-first');
        app(FundCashSession::class)->handle($this->actor, 'boundary-fund-first', $this->fundInput($this->checkoutSession->fresh(), $first));
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient, $maximum);
        $this->confirmMovement($recipient, $this->movementConfirmation($movement, $maximum));
        $second = $this->confirmedSource($maximum, 'boundary-source-second');
        app(FundCashSession::class)->handle($this->actor, 'boundary-fund-second', $this->fundInput($this->checkoutSession->fresh(), $second));
        $count = $this->approveCashCount($this->beginCashCount(), $maximum);
        $this->assertSame('199999999999999999998', $count->source_manifest['totals']['funding_amount']);
        $this->assertSame($maximum, $count->source_manifest['totals']['actual_remittance_amount']);
        $this->assertSame([$maximum, $maximum, '0'], [$count->expected_amount, $count->counted_amount, $count->difference_amount]);
        $this->assertLedgersReconcile();
    }
}

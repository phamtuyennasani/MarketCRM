<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\Sale;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Refunds\Services\SaleReturnFinancialService;
use RuntimeException;

final class HistoricalManualSplitFixtureTest extends RefundsCommandTestCase
{
    public function test_historical_checkpoint_does_not_change_current_policy_and_restores_binding_after_failure(): void
    {
        $this->prepareCheckout('0');
        $sale = Sale::query()->findOrFail($this->checkout('250000')['document_id']);
        $abstract = SaleReturnFinancialBridge::class;
        $binding = $this->app->getBindings()[$abstract];
        $this->assertFalse($this->app->isShared($abstract));
        $historical = $this->receiveHistoricalManualSplitReturn($sale, '2.5', 'fixture-old-return');
        $this->assertSame(['LEGACY_MANUAL_SPLIT', 'PENDING_REVIEW', '150000'], [
            $historical->settlement_policy, $historical->status, $this->account()->balance,
        ]);
        $this->assertSame($binding, $this->app->getBindings()[$abstract]);
        $this->assertFalse($this->app->isShared($abstract));
        $this->assertInstanceOf(SaleReturnFinancialService::class, $this->app->make($abstract));
        $this->assertNotSame($this->app->make($abstract), $this->app->make($abstract));

        try {
            $this->withHistoricalManualSplitReturnFixture(static fn () => throw new RuntimeException('Fixture seed interrupted.'));
            $this->fail('Expected the fixture seed to fail.');
        } catch (RuntimeException $error) {
            $this->assertSame('Fixture seed interrupted.', $error->getMessage());
        }
        $this->assertSame($binding, $this->app->getBindings()[$abstract]);
        $this->assertFalse($this->app->isShared($abstract));
        $this->assertInstanceOf(SaleReturnFinancialService::class, $this->app->make($abstract));
        $this->assertNotSame($this->app->make($abstract), $this->app->make($abstract));

        $current = $this->app->make($abstract);
        $this->app->instance($abstract, $current);
        try {
            $this->withHistoricalManualSplitReturnFixture(static fn () => throw new RuntimeException('Shared fixture seed interrupted.'));
            $this->fail('Expected the shared fixture seed to fail.');
        } catch (RuntimeException $error) {
            $this->assertSame('Shared fixture seed interrupted.', $error->getMessage());
        }
        $this->assertSame($binding, $this->app->getBindings()[$abstract]);
        $this->assertTrue($this->app->isShared($abstract));
        $this->assertSame($current, $this->app->make($abstract));

        $received = $this->receiveReturn($sale, '2.5', 'fixture-current-return');
        $this->assertSame(['DEBT_FIRST', 'SETTLED', '100000', '50000'], [
            $received->settlement_policy, $received->status, $received->debt_cancel_amount, $this->account()->balance,
        ]);
        $this->assertSame('PENDING_REVIEW', $historical->fresh()->status);
        $this->assertLedgersReconcile();
    }
}

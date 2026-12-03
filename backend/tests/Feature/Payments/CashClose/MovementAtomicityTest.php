<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class MovementAtomicityTest extends CashMovementCommandTestCase
{
    public static function boundaries(): iterable
    {
        yield 'negative cash event' => ['insert into `cash_events`', null];
        yield 'cash projection' => ['update `cash_sessions`', null];
        yield 'final source backlink' => ['update `cash_fund_movements`', 'POSTED'];
        yield 'audit after proof' => ['insert into `audit_logs`', null];
        yield 'outer result finalize' => ['update `request_results`', null];
    }

    #[DataProvider('boundaries')]
    public function test_failure_after_a_real_write_rolls_back_all_money_and_retries_the_same_key_once(string $shape, ?string $binding): void
    {
        $this->prepareCorrectionReceipt();
        $recipient = $this->movementActor();
        $movement = $this->createMovement($recipient);
        $input = $this->movementConfirmation($movement, '60000', true);
        $input['preview_token'] = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $input)['preview_token'];
        $before = $this->rowDigests();
        $armed = true;
        $triggered = false;
        DB::listen(static function (QueryExecuted $query) use ($shape, $binding, &$armed, &$triggered): void {
            if ($armed && $query->connectionName === 'mysql' && str_starts_with(strtolower($query->sql), $shape)
                && ($binding === null || in_array($binding, $query->bindings, true))) {
                $armed = false;
                $triggered = true;
                throw new RuntimeException('B17 injected failure after the real write.');
            }
        });
        try {
            app(ConfirmCashFundMovement::class)->handle($recipient, 'movement-atomic-confirm', $input);
            $this->fail('The owning transaction must reach the selected actual write.');
        } catch (RuntimeException $error) {
            $this->assertSame('B17 injected failure after the real write.', $error->getMessage());
        } finally {
            $armed = false;
        }
        $this->assertTrue($triggered);
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
        $this->assertSame('PENDING_CONFIRMATION', $movement->fresh()->status);
        $this->assertSame('300000', $this->checkoutSession->fresh()->posted_balance);
        $result = app(ConfirmCashFundMovement::class)->handle($recipient, 'movement-atomic-confirm', $input);
        $this->assertSame('60000', $result['actual_amount']);
        $this->assertSame('240000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertSame(1, DB::table('cash_events')->where('cash_fund_movement_id', $movement->id)->count());
        $this->assertSame(1, DB::table('request_results')->where('request_key', 'movement-atomic-confirm')->count());
        $this->assertLedgersReconcile();
    }
}

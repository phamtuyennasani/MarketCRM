<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\RefundObligation;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\ApproveReturnResolution;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\CreatePayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Actions\PreviewRefundPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PreviewReturnResolution;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
class AtomicityTest extends RefundsCommandTestCase
{
    /** @return iterable<string,array{string,string,string,string|null}> */
    public static function writes(): iterable
    {
        foreach (['sale_returns', 'sale_return_lines', 'stock_events', 'stock_movements', 'return_financial_resolutions', 'notification_events', 'audit_logs'] as $table) {
            yield 'AUTO insert '.$table => ['AUTO', $table, 'insert', null];
        }
        foreach (['stock_balances', 'request_results'] as $table) {
            yield 'AUTO update '.$table => ['AUTO', $table, 'update', null];
        }
        foreach (['receivable_entries', 'refund_obligations', 'notification_events', 'audit_logs'] as $table) {
            yield 'APPROVE insert '.$table => ['APPROVE', $table, 'insert', null];
        }
        foreach (['customer_site_accounts', 'request_results'] as $table) {
            yield 'APPROVE update '.$table => ['APPROVE', $table, 'update', null];
        }
        yield 'APPROVE staged' => ['APPROVE', 'return_financial_resolutions', 'update', 'POSTING'];
        yield 'APPROVE final' => ['APPROVE', 'return_financial_resolutions', 'update', 'APPROVED_PENDING_PAYOUT'];
        foreach (['refund_payout_intents', 'audit_logs'] as $table) {
            yield 'INTENT insert '.$table => ['INTENT', $table, 'insert', null];
        }
        foreach (['refund_obligations', 'request_results'] as $table) {
            yield 'INTENT update '.$table => ['INTENT', $table, 'update', null];
        }
        foreach (['refund_payouts', 'cash_events', 'audit_logs'] as $table) {
            yield 'POST insert '.$table => ['POST', $table, 'insert', null];
        }
        foreach (['cash_sessions', 'refund_payouts', 'refund_payout_intents', 'refund_obligations', 'request_results'] as $table) {
            yield 'POST update '.$table => ['POST', $table, 'update', null];
        }
        foreach (['refund_payout_intents', 'refund_obligations', 'request_results'] as $table) {
            yield 'CANCEL update '.$table => ['CANCEL', $table, 'update', null];
        }
        yield 'CANCEL audit' => ['CANCEL', 'audit_logs', 'insert', null];
    }

    #[DataProvider('writes')]
    public function test_fault_after_real_persisted_write_rolls_back_every_table_and_retry_commits_once(string $operation, string $table, string $verb, ?string $phase): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->findOrFail($this->checkout()['document_id']);
        $requestKey = 'refund-atomic-command';
        if ($operation === 'AUTO') {
            $input = $this->receiveReturnInput($sale);
            $call = fn (): array => app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, $requestKey, $input);
        } else {
            $resolution = $this->receiveHistoricalManualSplitReturn($sale);
            $input = $this->returnApprovalInput($resolution);
            $preview = app(PreviewReturnResolution::class)->handle($this->actor, $input);
            $input['preview_token'] = $preview['preview_token'];
            if ($operation === 'APPROVE') {
                $call = fn (): array => app(ApproveReturnResolution::class)->handle($this->actor, $requestKey, $input);
            } else {
                $approved = app(ApproveReturnResolution::class)->handle($this->actor, 'refund-atomic-setup-approve', $input);
                $obligation = RefundObligation::query()->findOrFail($approved['refund_obligation_id']);
                if ($operation === 'INTENT') {
                    $input = $this->payoutIntentInput($obligation, '100000');
                    $preview = app(PreviewRefundPayoutIntent::class)->handle($this->actor, $input);
                    $input['preview_token'] = $preview['preview_token'];
                    $call = fn (): array => app(CreatePayoutIntent::class)->handle($this->actor, $requestKey, $input);
                } else {
                    $intent = $this->createIntent($obligation);
                    if ($operation === 'POST') {
                        $input = $this->confirmationInput($intent, '60000', true);
                        $call = fn (): array => app(PostRefundPayout::class)->handle($this->actor, $requestKey, $input);
                    } else {
                        $input = ['schema' => 1, 'payout_intent_id' => $intent->id, 'expected_version' => 1,
                            'confirmed_not_delivered' => true, 'reason' => 'Xác nhận toàn bộ lần giao chưa thực hiện.'];
                        $call = fn (): array => app(CancelPayoutIntent::class)->handle($this->actor, $requestKey, $input);
                    }
                }
            }
        }
        $before = $this->rowDigests();
        $armed = true;
        $reached = false;
        DB::listen(function (QueryExecuted $query) use ($table, $verb, $phase, &$armed, &$reached): void {
            $pattern = '/^'.preg_quote($verb, '/').'(?:\s+ignore)?\s+(?:into\s+)?`'.preg_quote($table, '/').'`(?:\s|\()/i';
            if ($armed && $query->connectionName === 'mysql' && preg_match($pattern, $query->sql) === 1
                && ($phase === null || in_array($phase, $query->bindings, true))) {
                $armed = false;
                $reached = true;
                throw new RuntimeException('Injected refund fault after actual persisted SQL.');
            }
        });
        try {
            $call();
            $this->fail('Expected the actual SQL write to be reached.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected refund fault after actual persisted SQL.', $error->getMessage());
        } finally {
            $armed = false;
        }
        $this->assertTrue($reached);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(0, RequestResult::query()->where('request_key', $requestKey)->count());
        $result = $call();
        $after = $this->rowDigests();
        $this->assertRefundResult($result, $call());
        $this->assertSame($after, $this->rowDigests());
        $this->assertSame(1, RequestResult::query()->where('request_key', $requestKey)->count());
        $this->assertLedgersReconcile();
    }
}

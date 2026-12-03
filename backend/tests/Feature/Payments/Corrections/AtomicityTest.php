<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class AtomicityTest extends CorrectionsCommandTestCase
{
    /** @return iterable<string,array{string,string,string,string|null}> */
    public static function writes(): iterable
    {
        foreach (['root' => 'settlement_correction_roots', 'anchor' => 'settlement_correction_segments',
            'pending source' => 'settlement_corrections', 'audit' => 'audit_logs', 'notification outbox' => 'notification_events'] as $name => $table) {
            yield 'request '.$name => ['CREATE', $table, 'insert', null];
        }
        yield 'request result' => ['CREATE', 'request_results', 'update', null];
        foreach (['child segment' => 'settlement_correction_segments', 'refund source' => 'correction_refund_sources',
            'refund obligation' => 'refund_obligations', 'account effect' => 'settlement_correction_account_effects',
            'debt entry' => 'receivable_entries', 'posting marker' => 'settlement_correction_postings',
            'audit' => 'audit_logs', 'notification outbox' => 'notification_events'] as $name => $table) {
            yield 'approval '.$name => ['APPROVE', $table, 'insert', null];
        }
        foreach (['account projection' => 'customer_site_accounts', 'cash projection' => 'cash_sessions',
            'effect back reference' => 'settlement_correction_account_effects', 'segment finalization' => 'settlement_correction_segments',
            'root tip' => 'settlement_correction_roots', 'request result' => 'request_results'] as $name => $table) {
            yield 'approval '.$name => ['APPROVE', $table, 'update', null];
        }
        yield 'approval staged header' => ['APPROVE', 'settlement_corrections', 'update', 'POSTING'];
        yield 'approval finalized header before marker' => ['APPROVE', 'settlement_corrections', 'update', 'POSTED'];
    }

    #[DataProvider('writes')]
    public function test_fault_after_each_real_write_rolls_back_every_table_then_retry_and_replay_post_exactly_once(string $operation, string $table, string $verb, ?string $phase): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        // R0=300k, corrected R1=1.2m, debt available1m: net debt−700k and refund200k.
        // This one literal fixture exercises account, cash, segment and refund cycles together.
        $request = $this->correctionAmountInput($receipt, '1200000');
        if ($operation === 'CREATE') {
            $input = $this->confirmCorrection($request);
            $action = app(CreateSettlementCorrection::class);
        } else {
            $source = $this->createCorrection($request);
            $input = $this->confirmCorrectionApproval($source);
            $action = app(ApproveSettlementCorrection::class);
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
                throw new RuntimeException('Injected correction fault after real persisted SQL.');
            }
        });
        try {
            $action->handle($this->actor, 'atomic-correction', $input);
            $this->fail('The intended persisted-write fault must escape CommandRunner.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected correction fault after real persisted SQL.', $error->getMessage());
        } finally {
            $armed = false;
        }
        $this->assertTrue($reached, 'A test must reach its actual SQL write, not fail during setup or validation.');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'atomic-correction')->count());
        $result = $action->handle($this->actor, 'atomic-correction', $input);
        $posted = $this->rowDigests();
        $this->assertCommandResultSame($result, $action->handle($this->actor, 'atomic-correction', $input));
        $this->assertSame($posted, $this->rowDigests());
        $this->assertSame(1, RequestResult::query()->where('request_key', 'atomic-correction')->count());
        $this->assertSame(1, SettlementCorrection::query()->count());
        $this->assertSame($operation === 'CREATE' ? 'PENDING_APPROVAL' : 'POSTED', SettlementCorrection::query()->sole()->status);
        $this->assertSame($operation === 'CREATE' ? 1 : 2, DB::table('notification_events')->where('type', 'like', 'settlement-correction.%')->count());
        if ($operation === 'APPROVE') {
            $this->assertSame('0', $this->account()->balance);
            $this->assertSame('1200000', DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->sole()->posted_balance);
            $this->assertSame('200000', DB::table('refund_obligations')->sole()->remaining_amount);
        }
        $this->assertLedgersReconcile();
    }
}

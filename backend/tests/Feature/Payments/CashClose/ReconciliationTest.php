<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashHandoverLine;
use App\Models\CashSource;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class ReconciliationTest extends CashMovementCommandTestCase
{
    #[DataProvider('corruptions')]
    public function test_count_and_custody_without_an_eligible_source_are_reconciled_read_only(string $kind): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $receiver = $kind === 'MANAGER_PROJECTION' ? $this->movementActor(['cash.handover']) : $this->actor;
        $created = app(CreateCashHandover::class)->handle($this->actor, 'b17-reconcile-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'b17-reconcile-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => $kind === 'MANAGER_PROJECTION' ? 'MANAGER' : 'RETAINED', 'recipient_id' => $receiver->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
        if ($kind === 'MANAGER_PROJECTION') {
            app(ReceiveCashHandover::class)->handle($receiver, 'b17-reconcile-receive', ['handover_line_id' => $line->id, 'expected_version' => 1,
                'actual_amount' => '500000', 'evidence_note' => 'Quản lý đã tự đếm và thực nhận tiền bàn giao.']);
        }
        $this->assertSame(0, CashSource::query()->where('source_kind', 'HANDOVER_RECEIPT')->count());
        $before = $this->rowDigests();
        $valid = app(CashReconciliation::class)->reconcile();
        $this->assertTrue($valid['ok'], json_encode($valid['mismatches'], JSON_THROW_ON_ERROR));
        $this->assertSame([1, 1], [$valid['counts']['cash_counts'], $valid['counts']['cash_handovers']]);
        $this->assertSame($before, $this->rowDigests());
        if ($kind === 'COUNT_CUTOFF') {
            DB::table('cash_counts')->where('id', $count->id)->update(['cutoff_fingerprint' => str_repeat('a', 64)]);
        } elseif ($kind === 'RETAINED_SENT') {
            DB::table('cash_handovers')->where('id', $created['document_id'])->update(['sent_fingerprint' => str_repeat('a', 64)]);
        } else {
            DB::table('cash_handover_lines')->where('id', $line->id)->update(['accepted_amount' => '499999', 'outstanding_amount' => '1', 'status' => 'PARTIALLY_ACCEPTED']);
        }
        $before = $this->rowDigests();
        $invalid = app(CashReconciliation::class)->reconcile();
        $this->assertFalse($invalid['ok']);
        $this->assertContains($kind === 'COUNT_CUTOFF' ? $count->id : $created['document_id'], array_column($invalid['mismatches'], 'id'));
        $this->assertSame($before, $this->rowDigests());
    }

    /** @return iterable<string,array{string}> */
    public static function corruptions(): iterable
    {
        yield 'count cutoff with retained allocation and no cash source' => ['COUNT_CUTOFF'];
        yield 'retained allocation has no receipt or eligible cash source' => ['RETAINED_SENT'];
        yield 'actual manager custody does not create an eligible cash source' => ['MANAGER_PROJECTION'];
    }
}

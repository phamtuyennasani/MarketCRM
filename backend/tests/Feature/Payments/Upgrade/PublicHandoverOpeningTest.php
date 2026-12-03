<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Upgrade;

use App\Models\CashCount;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\CashSourceUse;
use App\Models\Shift;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Services\CashHandoverSourceProof;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\ShiftCommands;
use App\Support\Commands\RequestResultLookup;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

/** Proves the public opening contract against actual B13-B17 funding ancestors. */
final class PublicHandoverOpeningTest extends CashCloseCommandTestCase
{
    public function test_two_actual_handover_receipts_and_manager_source_keep_one_canonical_public_opening_after_counting(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $handover = app(CreateCashHandover::class)->handle($this->actor, 'b19-multi-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'b19-multi-send', ['handover_id' => $handover['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $handover['document_id'])->sole();
        $a = app(ReceiveCashHandover::class)->handle($this->actor, 'b19-multi-receive-a', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'actual_amount' => '200000', 'same_keeper_recount' => true, 'evidence_note' => 'Đếm và nhận thực tế phần đầu.']);
        $b = app(ReceiveCashHandover::class)->handle($this->actor, 'b19-multi-receive-b', ['handover_line_id' => $line->id,
            'expected_version' => 2, 'actual_amount' => '300000', 'same_keeper_recount' => true, 'evidence_note' => 'Đếm và nhận thực tế phần còn lại.']);
        $manager = $this->confirmedSource('100000', 'b19-multi-manager');
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b19-multi-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b19-multi-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $ids = [$a['cash_source_id'], $b['cash_source_id'], $manager->id];
        rsort($ids, SORT_STRING);
        $input = ['business_period_id' => $period['document_id'], 'site_id' => $this->site->id,
            'opening' => ['opening_amount' => '600000', 'cash_source_ids' => array_map(strtoupper(...), $ids)]];
        $opened = app(ShiftCommands::class)->open($this->actor, 'b19-multi-public-open', $input);
        $session = CashSession::query()->whereKey($opened['cash_session']['cash_session_id'])->firstOrFail();
        $this->assertSame('600000', $session->posted_balance);
        $this->assertSame(3, CashSourceUse::query()->where('cash_session_id', $session->id)->count());
        $later = $this->confirmedSource('50000', 'b19-multi-later');
        app(FundCashSession::class)->handle($this->actor, 'b19-multi-later-fund', $this->fundInput($session, $later));
        $begun = app(StockCountCommands::class)->begin($this->actor, 'b19-multi-public-count', ['site_id' => $this->site->id,
            'expected_shift_id' => $session->shift_id, 'version' => Shift::query()->findOrFail($session->shift_id)->version]);
        $this->assertSame('650000', CashCount::query()->whereKey($begun['cash_count_id'])->firstOrFail()->expected_amount);
        $before = $this->rowDigests();
        $replay = app(ShiftCommands::class)->open($this->actor, 'b19-multi-public-open', [...$input,
            'opening' => ['opening_amount' => '600000', 'cash_source_ids' => array_reverse($ids)]]);
        $this->assertCommandResultSame($opened, $replay);
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => 'shifts.open', 'request_key' => 'b19-multi-public-open', 'site_id' => $this->site->id]);
        $this->assertSame('600000', $lookup['cash_session']['posted_balance']);
        foreach ([$a, $b] as $received) {
            $uses = app(ReadSnapshot::class)->run(function () use ($received): array {
                $proof = app(CashHandoverSourceProof::class);

                return $proof->uses($proof->receipt($received['document_id']));
            });
            $this->assertCount(1, $uses);
            $this->assertSame($session->id, $uses[0]['cash_session_id']);
        }
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
        $this->assertSame($before, $this->rowDigests());
    }
}

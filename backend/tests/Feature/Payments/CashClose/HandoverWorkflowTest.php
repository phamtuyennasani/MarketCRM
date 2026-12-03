<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashSource;
use App\Models\Role;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ReleaseRetainedCash;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use Illuminate\Support\Facades\DB;

final class HandoverWorkflowTest extends CashCloseCommandTestCase
{
    public function test_actual_partial_next_shift_receipts_only_create_actual_sources_and_replay_once(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $receiver = $this->receiver();
        $created = app(CreateCashHandover::class)->handle($this->actor, 'handover-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'handover-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $receiver->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
        $before = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']);
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => '400000', 'evidence_note' => 'Đã đếm và thực nhận 400000 đồng.'];
        $received = app(ReceiveCashHandover::class)->handle($receiver, 'handover-receive', $input);
        $replay = app(ReceiveCashHandover::class)->handle($receiver, 'handover-receive', $input);
        $this->assertRefundResult($received, $replay);
        $this->assertSame($before, $this->rowDigests(array_keys($before)));
        $this->assertSame('400000', CashSource::query()->findOrFail($received['cash_source_id'])->confirmed_amount);
        $this->assertSame('100000', $line->fresh()->outstanding_amount);
        app(ReceiveCashHandover::class)->handle($receiver, 'handover-receive-later', [...$input, 'expected_version' => 2, 'actual_amount' => '100000']);
        $this->assertSame('ACCEPTED', $line->fresh()->status);
        $this->assertSame(2, DB::table('cash_handover_receipts')->count());
        $graph = app(ReadSnapshot::class)->run(fn () => app(CashHandoverState::class)->read(CashHandover::query()->findOrFail($created['document_id'])));
        $this->assertCount(2, $graph['receipts']);
        $this->assertSame([], $graph['source_uses']);
    }

    public function test_retained_release_reserves_parent_and_rolls_up_actual_receipt_once(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $receiver = $this->receiver();
        $created = app(CreateCashHandover::class)->handle($this->actor, 'retained-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'retained-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'RETAINED', 'recipient_id' => $this->actor->id, 'amount' => '500000']]]);
        $root = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
        $released = app(ReleaseRetainedCash::class)->handle($this->actor, 'retained-release', ['handover_line_id' => $root->id, 'expected_version' => 1,
            'destination_type' => 'NEXT_SHIFT', 'recipient_id' => $receiver->id, 'amount' => '400000']);
        $this->assertSame('500000', $root->fresh()->outstanding_amount);
        app(ReceiveCashHandover::class)->handle($receiver, 'retained-receive', ['handover_line_id' => $released['document_id'], 'expected_version' => 1,
            'actual_amount' => '300000', 'evidence_note' => 'Nhận thật một phần tiền người cũ đang giữ.']);
        $this->assertSame('300000', $root->fresh()->accepted_amount);
        $this->assertSame('200000', $root->fresh()->outstanding_amount);
        $this->assertSame(3, $root->fresh()->version);
        $this->assertSame('100000', CashHandoverLine::query()->findOrFail($released['document_id'])->outstanding_amount);
    }

    private function receiver(): User
    {
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $actor->sites()->attach($this->site);

        return $actor;
    }
}

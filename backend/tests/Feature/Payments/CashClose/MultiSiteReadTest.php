<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Livewire\CashCounts\Index as CountsIndex;
use App\Livewire\CashFundMovements\Index as MovementsIndex;
use App\Livewire\CashHandovers\Index as HandoversIndex;
use App\Models\CashCount;
use App\Models\CashFundMovement;
use App\Models\CashHandover;
use App\Models\ReceivableCutoverBatch;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\StockCountCommands;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

final class MultiSiteReadTest extends CashCloseApiTestCase
{
    public function test_real_two_site_lists_paginate_together_preserve_party_privacy_and_keep_transaction_context(): void
    {
        $this->frozen();
        $siteA = $this->site;
        $batchA = $this->batch;
        [$siteB, $batchB] = $this->secondFrozenSite();
        $this->site = $siteA;
        $this->batch = $batchA;
        $this->activateFixture();
        // Only test-only cutover admission metadata is seeded. Both legacy
        // closes and every money/count/handover below are actual commands.
        DB::transaction(function () use ($batchA, $batchB, $siteB): void {
            $epoch = (string) Str::uuid();
            $batchB->update(['state' => 'ACTIVE', 'version' => 2, 'activation_epoch_id' => $epoch,
                'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now(),
                'effective_business_period_id' => $batchA->effective_business_period_id]);
            SitePaymentSetting::query()->where('site_id', $siteB->id)->sole()->update(['enabled' => true, 'version' => 2,
                'activation_epoch_id' => $epoch, 'activated_by' => $this->actor->id, 'activated_at' => app(Clock::class)->now()]);
        });
        $receiver = $this->cashActor(['cash.handover', 'cash.remit']);
        $other = $this->cashActor(['cash.handover', 'cash.remit']);
        $receiver->sites()->attach($siteB);
        $other->sites()->attach($siteB);
        $a = $this->cashGraph($siteA, $batchA, $receiver, 'a', $other);
        $b = $this->cashGraph($siteB, $batchB, $receiver, 'b');
        $outside = Site::factory()->create();
        $sites = [$siteA->id, $siteB->id];
        $counts = app(CashCloseQuery::class);
        $movements = app(CashFundMovementQuery::class);
        $before = $this->rowDigests();

        // B is created after A. Global pagination must not concatenate the
        // first site's rows before the second site's newer rows.
        $expected = [$b['handover']->id, $a['handover']->id];
        $actual = [];
        foreach ([1, 2] as $page) {
            $result = $counts->handovers($this->actor, ['page' => $page, 'per_page' => 1], $sites);
            $this->assertSame(['current_page' => $page, 'per_page' => 1, 'total' => 2, 'last_page' => 2], $result['meta']);
            $actual[] = $result['data'][0]['id'];
        }
        $this->assertSame($expected, $actual);
        $this->assertSame(2, $counts->counts($this->actor, [], $sites)['meta']['total']);
        $this->assertSame(3, $movements->index($this->actor, [], $sites)['meta']['total']);
        $related = $counts->handovers($receiver, [], $sites);
        $this->assertSame(2, $related['meta']['total']);
        foreach ($related['data'] as $row) {
            $this->assertFalse($row['permissions']['full_view']);
            $this->assertArrayNotHasKey('counted_amount', $row);
            $this->assertArrayNotHasKey('cash_count', $row);
            $this->assertCount(1, $row['lines']);
            $this->assertSame($receiver->id, $row['lines'][0]['recipient_id']);
        }
        $relatedMovements = $movements->index($receiver, [], $sites);
        $this->assertSame(2, $relatedMovements['meta']['total']);
        $expectedMovementIds = [$a['movement']->id, $b['movement']->id];
        $actualMovementIds = array_column($relatedMovements['data'], 'id');
        sort($expectedMovementIds, SORT_STRING);
        sort($actualMovementIds, SORT_STRING);
        $this->assertSame($expectedMovementIds, $actualMovementIds);
        foreach ($relatedMovements['data'] as $row) {
            $this->assertSame($receiver->id, $row['recipient_id']);
            $this->assertArrayNotHasKey('posted_balance', $row);
        }
        $this->assertSame(1, $counts->handovers($other, [], $sites)['meta']['total']);
        $this->assertSame(1, $movements->index($other, [], $sites)['meta']['total']);
        $this->assertSame($before, $this->rowDigests());

        $this->actingAs($this->actor)->withSession(['crm.site_id' => $siteA->id]);
        foreach ([[CountsIndex::class, $a['count']->code, $b['count']->code],
            [HandoversIndex::class, $a['handover']->code, $b['handover']->code],
            [MovementsIndex::class, $a['movement']->code, $b['movement']->code]] as [$component, $codeA, $codeB]) {
            Livewire::test($component)->assertSet('siteId', '')->assertSee($codeA)->assertSee($codeB)
                ->set('siteId', $siteB->id)->assertSee($codeB)->assertDontSee($codeA);
            $this->assertSame($siteA->id, session('crm.site_id'));
            Livewire::test($component)->set('siteId', $outside->id)->assertForbidden();
        }
        $this->actingAs($receiver);
        Livewire::test(HandoversIndex::class)->assertSee($a['handover']->code)->assertSee($b['handover']->code)->assertDontSee('85000');
        Livewire::test(MovementsIndex::class)->assertSee($a['movement']->code)->assertSee($b['movement']->code);
        Livewire::test(CountsIndex::class)->assertForbidden();

        $this->authenticateApiDevice($receiver);
        foreach (['cash-handovers', 'cash-fund-movements'] as $resource) {
            $this->getJson('/api/v1/'.$resource)->assertUnprocessable();
            $this->getJson('/api/v1/'.$resource.'?site_id='.$siteA->id.'&site_ids[]='.$siteB->id)->assertUnprocessable();
            $this->getJson('/api/v1/'.$resource.'?site_id='.$outside->id)->assertForbidden();
            $this->getJson('/api/v1/'.$resource.'?site_id='.strtoupper($siteA->id))->assertOk()->assertJsonPath('meta.total', 1);
        }
        $this->getJson('/api/v1/cash-handovers?site_id='.$siteA->id)->assertOk()->assertJsonPath('meta.total', 1);
        $receiver->sites()->detach($siteB);
        foreach ([fn () => $counts->handovers($receiver, [], $sites), fn () => $movements->index($receiver, [], $sites)] as $read) {
            try {
                $read();
                $this->fail('A revoked assignment must invalidate the entire requested multi-site scope.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return array{Site,ReceivableCutoverBatch} */
    private function secondFrozenSite(): array
    {
        $this->site = Site::factory()->create(['code' => 'CASH-READ-B']);
        $this->actor->sites()->attach($this->site);
        $draft = app(SaveOpeningBalance::class)->handle($this->actor, 'cash-read-b-stock-save', [
            'site_id' => $this->site->id, 'code' => 'CASH-READ-B-STOCK', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '5', 'lines' => [[
                'lot_code' => 'CASH-READ-B-LOT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE',
                'qty' => '5', 'origin_received_at' => '2026-11-20T01:00:00Z',
            ]],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'cash-read-b-stock-post', ['opening_balance_id' => $draft['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'cash-read-b-legacy-open', [
            'site_id' => $this->site->id, 'business_period_id' => $this->batch->legacy_business_period_id])['document_id'];
        $count = $this->saveCount($this->beginCount('cash-read-b-legacy-begin'), key: 'cash-read-b-legacy-save');
        $this->closeCount($this->approveCount($count), 'cash-read-b-legacy-close');
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $this->site->id, 'code' => 'CASH-READ-B-CUTOVER', 'state' => 'LEGACY_FROZEN', 'version' => 1,
            'final_cutoff_at' => app(Clock::class)->now(), 'legacy_shift_id' => $this->shift,
            'legacy_business_period_id' => $snapshot->business_period_id, 'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint, 'source_note' => 'Fixture đối chiếu sạp B từ lần chốt thật.',
            'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => app(Clock::class)->now(),
        ]);
        SitePaymentSetting::query()->create(['site_id' => $this->site->id, 'enabled' => false, 'cutover_batch_id' => $batch->id, 'version' => 1]);

        return [$this->site, $batch];
    }

    /** @return array{count:CashCount,handover:CashHandover,movement:CashFundMovement} */
    private function cashGraph(Site $site, ReceivableCutoverBatch $batch, User $receiver, string $tag, ?User $other = null): array
    {
        $this->site = $site;
        $this->batch = $batch;
        $source = $this->confirmedSource('100000', 'cash-read-'.$tag.'-source');
        $this->checkoutSession = $this->openCash('100000', [$source->id], 'cash-read-'.$tag.'-open');
        $this->shift = $this->checkoutSession->shift_id;
        $movement = $this->postedMovement($receiver, '10000', $tag.'-own');
        if ($other !== null) {
            $this->postedMovement($other, '5000', $tag.'-other');
        }
        $commands = app(StockCountCommands::class);
        $shift = Shift::query()->findOrFail($this->shift);
        $begun = $commands->begin($this->actor, 'cash-read-'.$tag.'-begin', ['site_id' => $site->id,
            'expected_shift_id' => $shift->id, 'version' => $shift->version]);
        $count = CashCount::query()->findOrFail($begun['cash_count_id']);
        app(SaveCashCount::class)->handle($this->actor, 'cash-read-'.$tag.'-count-save', ['cash_count_id' => $count->id,
            'expected_version' => $count->version, 'counted_amount' => $count->expected_amount, 'reason' => 'Kiểm đếm thực tế để kiểm tra quyền đọc.']);
        app(SubmitCashCount::class)->handle($this->actor, 'cash-read-'.$tag.'-count-submit', ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        app(ApproveCashCount::class)->handle($this->actor, 'cash-read-'.$tag.'-count-approve', ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        $stock = StockCount::query()->findOrFail($begun['document_id']);
        $lines = $stock->lines()->get()->map(fn ($line): array => ['id' => $line->id, 'actual_qty' => $line->book_qty,
            'new_waste_qty' => '0', 'waste_reason_id' => null, 'adjustment_reason_id' => null, 'verification_note' => null, 'notes' => null])->all();
        $commands->change($this->actor, $stock->id, 'cash-read-'.$tag.'-stock-save', ['version' => $stock->version, 'lines' => $lines], 'save');
        foreach (['submit', 'approve'] as $verb) {
            $commands->change($this->actor, $stock->id, 'cash-read-'.$tag.'-stock-'.$verb, ['version' => $stock->fresh()->version], $verb);
        }
        $commands->close($this->actor, $shift->id, 'cash-read-'.$tag.'-close', ['version' => $shift->fresh()->version,
            'stock_count_id' => $stock->id, 'stock_count_version' => $stock->fresh()->version,
            'cash_count_id' => $count->id, 'cash_count_version' => $count->fresh()->version]);
        $created = app(CreateCashHandover::class)->handle($this->actor, 'cash-read-'.$tag.'-handover-create', [
            'cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        $allocation = [['destination_type' => 'MANAGER', 'recipient_id' => $receiver->id, 'amount' => $other === null ? '90000' : '40000']];
        if ($other !== null) {
            $allocation[] = ['destination_type' => 'MANAGER', 'recipient_id' => $other->id, 'amount' => '45000'];
        }
        app(SendCashHandover::class)->handle($this->actor, 'cash-read-'.$tag.'-handover-send', [
            'handover_id' => $created['document_id'], 'expected_version' => 1, 'lines' => $allocation]);

        return ['count' => $count->fresh(), 'handover' => CashHandover::query()->findOrFail($created['document_id']), 'movement' => $movement];
    }

    private function postedMovement(User $recipient, string $amount, string $tag): CashFundMovement
    {
        $input = ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->checkoutSession->id,
            'expected_shift_id' => $this->shift, 'expected_cash_version' => $this->checkoutSession->fresh()->version,
            'recipient_id' => $recipient->id, 'amount' => $amount, 'reason' => 'Nộp và nhận thật để kiểm tra phạm vi đọc.'];
        $preview = app(PreviewCashFundMovement::class)->handle($this->actor, $input);
        $result = app(CreateCashFundMovement::class)->handle($this->actor, 'cash-read-'.$tag.'-create', [...$input, 'preview_token' => $preview['preview_token']]);
        $confirmation = ['schema' => 1, 'movement_id' => $result['document_id'], 'expected_version' => 1,
            'expected_shift_id' => $this->shift, 'actual_amount' => $amount, 'remainder_not_delivered' => false,
            'reason' => 'Tôi đã trực tiếp kiểm đếm và nhận đúng số tiền.'];
        $preview = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $confirmation);
        app(ConfirmCashFundMovement::class)->handle($recipient, 'cash-read-'.$tag.'-confirm', [...$confirmation, 'preview_token' => $preview['preview_token']]);

        return CashFundMovement::query()->findOrFail($result['document_id']);
    }
}

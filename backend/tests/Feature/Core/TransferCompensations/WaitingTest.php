<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\Reason;
use App\Models\StockEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use PHPUnit\Framework\Attributes\DataProvider;

class WaitingTest extends TransferCompensationTestCase
{
    public function test_ac48_metadata_can_be_confirmed_without_an_open_source_shift_and_resumes_without_reconfirming_unchanged_facts(): void
    {
        $transfer = $this->compensationFixture(openSource: false);
        $events = StockEvent::count();
        $version = $transfer->version;
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $facts = $this->facts($transfer, $case);
        $this->assertSame(['SOURCE' => true, 'DESTINATION' => true], $facts['confirmation_valid']);
        $confirmationIds = TransferCompensationConfirmation::query()->pluck('id')->all();
        $waiting = $this->resolveCompensation($transfer, $case, 'resolve-without-source-shift');
        $this->assertSame('WAITING', $waiting['status']);
        $this->assertContains($this->site->id, array_column($waiting['wait_reasons'], 'site_id'));
        $this->assertContains('SOURCE', array_column($waiting['wait_reasons'], 'endpoint'));
        $this->assertSame([], $waiting['posting_ids']);
        $this->assertSame([], $waiting['stock_event_ids']);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame($version, $transfer->fresh()->version);
        $this->assertSame(1, TransferCompensation::query()->sole()->version);

        $this->openSourceNextPeriod();
        $ready = $this->facts($transfer, $case);
        $this->assertSame($facts['source_fingerprint'], $ready['source_fingerprint']);
        $this->assertSame($facts['destination_fingerprint'], $ready['destination_fingerprint']);
        $this->assertSame(['SOURCE' => true, 'DESTINATION' => true], $ready['confirmation_valid']);
        $this->assertEqualsCanonicalizing($confirmationIds, TransferCompensationConfirmation::query()->pluck('id')->all());
        $this->assertSame('POSTED', $this->resolveCompensation($transfer, $case, 'resolve-after-source-open')['status']);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('21.000', $this->siteQty($this->destination));
    }

    /** @return array<string, array{bool}> */
    public static function countingEndpoints(): array
    {
        return ['source counting' => [true], 'destination counting' => [false]];
    }

    #[DataProvider('countingEndpoints')]
    public function test_ac48_counting_at_either_endpoint_waits_without_posting_then_resumes_with_valid_confirmations(bool $source): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $facts = $this->facts($transfer, $case);
        $count = $source ? $this->beginCount('source-count-after-confirmations') : $this->beginDestinationCount();
        $events = StockEvent::count();
        $current = $this->facts($transfer, $case);
        $this->assertSame($facts['source_fingerprint'], $current['source_fingerprint']);
        $this->assertSame($facts['destination_fingerprint'], $current['destination_fingerprint']);
        $this->assertSame(['SOURCE' => true, 'DESTINATION' => true], $current['confirmation_valid']);
        $waiting = $this->resolveCompensation($transfer, $case, 'resolve-while-counting');
        $this->assertSame('WAITING', $waiting['status']);
        $this->assertContains($source ? $this->site->id : $this->destination->id, array_column($waiting['wait_reasons'], 'site_id'));
        $this->assertSame(0, TransferCompensationPosting::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));

        app(CancelStockCount::class)->handle($this->actor, $count->id, 'cancel-waiting-count', ['version' => $count->fresh()->version]);
        $this->assertSame(['SOURCE' => true, 'DESTINATION' => true], $this->facts($transfer, $case)['confirmation_valid']);
        $this->assertSame('POSTED', $this->resolveCompensation($transfer, $case, 'resolve-after-count-cancel')['status']);
        $this->assertSame($events + 3, StockEvent::count());
        $this->assertSame(2, TransferCompensationConfirmation::count());
    }

    public function test_a_changed_source_stock_fact_requires_only_source_reconfirmation_and_never_reuses_the_old_preview(): void
    {
        $transfer = $this->compensationFixture(countCorrection: false);
        $case = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4'));
        $this->confirmBoth($transfer, $case);
        $before = $this->facts($transfer, $case);
        $oldPreview = $this->resolveInput($transfer, $case);
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        app(PostWaste::class)->handle($this->actor, 'source-fact-changed', [
            'site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '0.1', 'reason_id' => $reason->id]],
        ]);
        $after = $this->facts($transfer, $case);
        $this->assertNotSame($before['source_fingerprint'], $after['source_fingerprint']);
        $this->assertSame($before['destination_fingerprint'], $after['destination_fingerprint']);
        $this->assertSame(['SOURCE' => false, 'DESTINATION' => true], $after['confirmation_valid']);
        $waiting = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'],
            'resolve-stale-source-confirmation', $oldPreview);
        $this->assertSame('WAITING', $waiting['status']);
        $this->assertSame(0, TransferCompensationPosting::count());
        $this->confirmCompensation($transfer, $case, true, 'reconfirm-changed-source');
        $this->assertSame(['SOURCE' => true, 'DESTINATION' => true], $this->facts($transfer, $case)['confirmation_valid']);
        $this->domain('TRANSFER_COMPENSATION_PREVIEW_CHANGED', fn () => app(ResolveTransferDifference::class)
            ->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'resolve-reconfirmed-old-preview', $oldPreview));
        $this->assertSame('POSTED', $this->resolveCompensation($transfer, $case, 'resolve-current-source')['status']);
        $this->assertSame('0.500', $this->siteQty($this->site));
        $this->assertSame('20.400', $this->siteQty($this->destination));
        $this->assertSame(3, TransferCompensationConfirmation::count());
    }
}

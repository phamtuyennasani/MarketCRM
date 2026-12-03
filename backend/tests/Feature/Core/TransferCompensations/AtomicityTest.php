<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\NotificationEvent;
use App\Models\RequestResult;
use App\Models\StockEvent;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class AtomicityTest extends TransferCompensationTestCase
{
    /** @return array<string, array{string}> */
    public static function failurePoints(): array
    {
        return ['after count compensation' => ['COUNT_CORRECTION'], 'after supplemental dispatch' => ['SUPPLEMENT_DISPATCH'],
            'after supplemental receipt' => ['SUPPLEMENT_RECEIPT'], 'after outbox audit and result' => ['RESULT_AND_OUTBOX']];
    }

    #[DataProvider('failurePoints')]
    public function test_each_late_failure_rolls_back_the_entire_chain_and_retry_posts_exactly_once(string $point): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $input = $this->resolveInput($transfer, $case);
        $before = $this->counts();
        $state = $this->transferState($transfer);
        $caseBefore = TransferCompensation::query()->sole()->getRawOriginal();
        $parentVersion = $transfer->fresh()->version;
        $snapshotBefore = $this->originalSnapshot->fresh()->getRawOriginal();
        $hook = $point === 'RESULT_AND_OUTBOX' ? 'eloquent.updated: '.RequestResult::class : 'eloquent.updated: '.TransferCompensationPosting::class;
        $reached = false;
        Event::listen($hook, function (object $document) use ($point, $before, &$reached): void {
            if ($document instanceof TransferCompensationPosting && $document->status === 'POSTED' && $document->stage === $point) {
                $event = StockEvent::query()->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')
                    ->where('source_document_id', $document->id)->sole();
                $this->assertSame($point === 'COUNT_CORRECTION' ? 1 : 2, $event->movements()->count());
                $reached = true;
            }
            if ($document instanceof RequestResult && $document->operation === ResolveTransferDifference::OPERATION
                && $document->posted_at !== null && ($document->result_payload['status'] ?? null) === 'POSTED') {
                $this->assertSame(3, TransferCompensationPosting::query()->where('status', 'POSTED')->count());
                $this->assertSame($before['stock_events'] + 3, StockEvent::count());
                $this->assertGreaterThan($before['notification_events'], NotificationEvent::count());
                $reached = true;
            }
            if ($reached) {
                throw new RuntimeException('Injected compensation failure: '.$point);
            }
        });
        try {
            app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'atomic-compensation', $input);
            $this->fail('The fault must interrupt the complete compensation transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected compensation failure: '.$point, $exception->getMessage());
        } finally {
            Event::forget($hook);
        }
        $this->assertTrue($reached, 'The failure hook must run after its intended stock stage or committed-result write.');
        $this->assertSame($before, $this->counts());
        $this->assertSame($state, $this->transferState($transfer));
        $this->assertSame($parentVersion, $transfer->fresh()->version);
        $this->assertSame($caseBefore, TransferCompensation::query()->sole()->getRawOriginal());
        $this->assertSame($snapshotBefore, $this->originalSnapshot->fresh()->getRawOriginal());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('20.000', $this->siteQty($this->destination));

        $result = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'atomic-compensation', $input);
        $replay = app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], 'atomic-compensation', $input);
        $this->assertSameResult($result, $replay);
        $this->assertPostedChain($result, true);
        $this->assertSame($before['stock_events'] + 3, StockEvent::count());
        $this->assertSame($before['stock_movements'] + 5, DB::table('stock_movements')->count());
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $result = [];
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'request_results', 'audit_logs', 'notification_events',
            'transfer_compensations', 'transfer_compensation_confirmations', 'transfer_compensation_postings', 'transfer_discrepancy_links',
            'inventory_adjustments', 'inventory_adjustment_lines', 'shift_close_snapshots'] as $table) {
            $result[$table] = DB::table($table)->count();
        }

        return $result;
    }
}

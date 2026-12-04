<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Transfers;

use App\Models\Lot;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferLine;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\CancelTransfer;
use App\Modules\Transfers\Actions\CancelTransferCompensation;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\CompleteTransferInspection;
use App\Modules\Transfers\Actions\ConfirmTransferCompensation;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\CreateTransferCompensation;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferCompensation;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use App\Modules\Transfers\Actions\RecordTransitWaste;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use App\Modules\Transfers\Actions\UpdateTransfer;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\AuthenticatesApiDevice;

final class IndependentSitesTransferDisabledTest extends SalesTestCase
{
    use AuthenticatesApiDevice;

    public function test_every_transfer_api_write_and_preview_endpoint_returns_410_and_writes_nothing(): void
    {
        $this->stock(['50']);
        $destination = Site::factory()->create(['code' => 'IND-B']);
        $this->actor->sites()->attach($destination);
        $this->authenticateApiDevice($this->actor);
        $transferId = (string) Str::uuid();
        $resolutionId = (string) Str::uuid();
        $compensationId = (string) Str::uuid();
        $headers = ['Idempotency-Key' => 'transfer-blocked-key'];
        $before = [
            'transfers' => DB::table('transfers')->count(),
            'stock_events' => DB::table('stock_events')->count(),
            'request_results' => DB::table('request_results')->count(),
            'audit_logs' => DB::table('audit_logs')->count(),
        ];

        $requests = [
            ['GET', '/api/v1/transfer-options?site_id='.$this->site->id],
            ['POST', '/api/v1/transfers'],
            ['PATCH', '/api/v1/transfers/'.$transferId],
            ['POST', '/api/v1/transfers/'.$transferId.'/cancel'],
            ['POST', '/api/v1/transfers/'.$transferId.'/dispatch/preview'],
            ['POST', '/api/v1/transfers/'.$transferId.'/dispatch'],
            ['POST', '/api/v1/transfers/'.$transferId.'/receipts/preview'],
            ['POST', '/api/v1/transfers/'.$transferId.'/receipts'],
            ['POST', '/api/v1/transfers/'.$transferId.'/inspections'],
            ['POST', '/api/v1/transfers/'.$transferId.'/transit-wastes/preview'],
            ['POST', '/api/v1/transfers/'.$transferId.'/transit-wastes'],
            ['POST', '/api/v1/transfers/'.$transferId.'/resolutions'],
            ['POST', '/api/v1/transfers/'.$transferId.'/resolutions/'.$resolutionId.'/receipts'],
            ['POST', '/api/v1/transfers/'.$transferId.'/resolutions/'.$resolutionId.'/confirm-remainder'],
            ['POST', '/api/v1/transfers/'.$transferId.'/resolutions/'.$resolutionId.'/close-remainder'],
            ['GET', '/api/v1/transfers/'.$transferId.'/compensation-options?site_id='.$this->site->id],
            ['POST', '/api/v1/transfers/'.$transferId.'/compensations'],
            ['POST', '/api/v1/transfers/'.$transferId.'/compensations/'.$compensationId.'/confirm'],
            ['POST', '/api/v1/transfers/'.$transferId.'/compensations/'.$compensationId.'/preview'],
            ['POST', '/api/v1/transfers/'.$transferId.'/compensations/'.$compensationId.'/resolve'],
            ['POST', '/api/v1/transfers/'.$transferId.'/compensations/'.$compensationId.'/cancel'],
        ];

        foreach ($requests as [$method, $uri]) {
            $this->json($method, $uri, ['source_site_id' => $this->site->id, 'destination_site_id' => $destination->id], $headers)
                ->assertStatus(410)
                ->assertJsonPath('code', InterSiteTransferDisabled::CODE);
        }

        $this->assertSame($before, [
            'transfers' => DB::table('transfers')->count(),
            'stock_events' => DB::table('stock_events')->count(),
            'request_results' => DB::table('request_results')->count(),
            'audit_logs' => DB::table('audit_logs')->count(),
        ]);
    }

    public function test_all_transfer_domain_actions_and_ledger_transit_events_are_blocked(): void
    {
        $this->stock(['20']);
        $id = (string) Str::uuid();
        $calls = [
            fn () => app(CreateTransfer::class)->handle($this->actor, 'k1', []),
            fn () => app(UpdateTransfer::class)->handle($this->actor, $id, 'k2', []),
            fn () => app(CancelTransfer::class)->handle($this->actor, $id, 'k3', []),
            fn () => app(PreviewDispatch::class)->handle($this->actor, $id, []),
            fn () => app(DispatchTransfer::class)->handle($this->actor, $id, 'k4', []),
            fn () => app(PreviewTransferReceipt::class)->handle($this->actor, $id, []),
            fn () => app(ReceiveTransfer::class)->handle($this->actor, $id, 'k5', []),
            fn () => app(CompleteTransferInspection::class)->handle($this->actor, $id, 'k6', []),
            fn () => app(PreviewTransitWaste::class)->handle($this->actor, $id, []),
            fn () => app(RecordTransitWaste::class)->handle($this->actor, $id, 'k7', []),
            fn () => app(CreateTransferReturn::class)->handle($this->actor, $id, 'k8', []),
            fn () => app(ReceiveTransferReturn::class)->handle($this->actor, $id, $id, 'k9', []),
            fn () => app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $id, $id, 'k10', []),
            fn () => app(CloseTransferReturnRemainder::class)->handle($this->actor, $id, $id, 'k11', []),
            fn () => app(CreateTransferCompensation::class)->handle($this->actor, $id, 'k12', []),
            fn () => app(ConfirmTransferCompensation::class)->handle($this->actor, $id, $id, 'k13', []),
            fn () => app(PreviewTransferCompensation::class)->handle($this->actor, $id, $id, []),
            fn () => app(ResolveTransferDifference::class)->handle($this->actor, $id, $id, 'k14', []),
            fn () => app(CancelTransferCompensation::class)->handle($this->actor, $id, $id, 'k15', []),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('Expected inter-site transfer action to be disabled.');
            } catch (DomainError $error) {
                $this->assertSame(InterSiteTransferDisabled::CODE, $error->errorCode);
                $this->assertSame(410, $error->httpStatus);
            }
        }

        $location = StockLocation::query()->where('site_id', $this->site->id)->firstOrFail();
        $transitPairs = [
            ['TRANSFER_DISPATCH', 'TRANSFER'],
            ['TRANSFER_RECEIPT', 'TRANSFER_RECEIPT'],
            ['TRANSIT_WASTE', 'TRANSFER_TRANSIT_WASTE'],
            ['TRANSFER_RETURN_RECEIPT', 'TRANSFER_RETURN_RECEIPT'],
            ['TRANSFER_ADDITIONAL_DISPATCH', 'TRANSFER_COMPENSATION_POSTING'],
            ['TRANSFER_ADDITIONAL_RECEIPT', 'TRANSFER_COMPENSATION_POSTING'],
        ];
        $periodId = Shift::query()->findOrFail($this->shift)->business_period_id;
        foreach ($transitPairs as [$type, $sourceType]) {
            DB::transaction(function () use ($type, $sourceType, $id, $location, $periodId): void {
                try {
                    app(PostStockEvent::class)->post($this->actor, $type, $sourceType, $id, 'ledger-'.$type, [[
                        'site_id' => $this->site->id, 'location_id' => $location->id, 'lot_id' => $this->lots[0]->id,
                        'condition' => 'SELLABLE', 'qty_delta' => '-1.000', 'shift_id' => $this->shift, 'business_period_id' => $periodId,
                    ]]);
                    $this->fail('Expected PostStockEvent to reject '.$type);
                } catch (DomainError $error) {
                    $this->assertSame(InterSiteTransferDisabled::CODE, $error->errorCode);
                    $this->assertSame(410, $error->httpStatus);
                }
            });
        }
    }

    public function test_site_with_zero_stock_cannot_sell_from_another_sites_inventory_for_same_product(): void
    {
        $this->stock(['200']);
        $emptySite = Site::factory()->create(['code' => 'IND-EMPTY']);
        $this->actor->sites()->attach($emptySite);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'empty-site-open', [
            'site_id' => $emptySite->id, 'code' => 'OP-EMPTY', 'opening_at' => '2026-12-01T16:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'empty-site-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $periodId = Shift::query()->findOrFail($this->shift)->business_period_id;
        $emptyShift = app(OpenShift::class)->handle($this->actor, 'empty-site-shift', [
            'site_id' => $emptySite->id, 'business_period_id' => $periodId,
        ])['document_id'];

        try {
            app(PreviewSale::class)->handle($this->actor, [
                'site_id' => $emptySite->id, 'expected_shift_id' => $emptyShift, 'sale_kind' => 'RETAIL', 'customer_id' => null,
                'groups' => [['product_id' => $this->product->id, 'total_qty' => '1', 'unit_price' => '15000']],
            ]);
            $this->fail('Site A with 0 stock must not sell Site B inventory.');
        } catch (DomainError $error) {
            $this->assertSame('INSUFFICIENT_STOCK', $error->errorCode);
        }
    }

    public function test_historical_transfer_records_remain_readable_for_audit_and_reconciliation(): void
    {
        $this->stock(['10']);
        $source = Site::factory()->create(['code' => 'IND-HIST']);
        $this->actor->sites()->attach($source);
        $lot = Lot::query()->findOrFail($this->lots[0]->id);
        $transfer = Transfer::factory()->dispatched()->create([
            'source_site_id' => $source->id, 'destination_site_id' => $this->site->id, 'created_by' => $this->actor->id,
        ]);
        $line = TransferLine::factory()->create(['transfer_id' => $transfer->id, 'lot_id' => $lot->id, 'product_id' => $lot->product_id]);
        $receipt = TransferReceipt::factory()->create([
            'transfer_id' => $transfer->id, 'site_id' => $this->site->id, 'shift_id' => $this->shift,
            'total_declared_qty' => '1', 'total_accepted_qty' => '0', 'total_excess_qty' => '1',
        ]);
        $receiptLine = TransferReceiptLine::factory()->excess()->create([
            'transfer_line_id' => $line->id, 'transfer_receipt_id' => $receipt->id,
            'declared_qty' => '1', 'accepted_qty' => '0', 'excess_qty' => '1',
        ]);
        $discrepancy = TransferDiscrepancy::factory()->excess()->create([
            'transfer_receipt_line_id' => $receiptLine->id, 'created_by' => $this->actor->id,
        ]);

        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/transfers?site_id='.$this->site->id)->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/transfers/'.$transfer->id)->assertOk()->assertJsonPath('data.id', $transfer->id);
        $this->getJson('/api/v1/transfer-discrepancies?site_id='.$this->site->id)->assertOk()->assertJsonPath('pagination.total', 1);
        $this->getJson('/api/v1/transfer-discrepancies/'.$discrepancy->id)->assertOk()->assertJsonPath('data.id', $discrepancy->id);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Models\Attachment;
use App\Models\InventoryAdjustmentLine;
use App\Models\Lot;
use App\Models\LotValuationRequest;
use App\Models\NotificationEvent;
use App\Models\Product;
use App\Models\PurchasePlan;
use App\Models\Reason;
use App\Models\ReportExport;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\User;
use App\Modules\Catalog\StoreProductImage;
use App\Modules\Inventory\Actions as Inventory;
use App\Modules\Inventory\Attachments\StoreInventoryImage;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Inventory\Services\LotValuationProcessor;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\Actions\StoreReceiptImage;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Reporting\Services\ReportExportService;
use App\Modules\Sales\Actions as Sales;
use App\Modules\Sales\Attachments\StoreSaleReturnImage;
use App\Modules\Sales\Services\SaleCorrectionState;
use App\Modules\Shifts\Actions as Shifts;
use App\Modules\Transfers\Actions as Transfers;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Support\Backup\BackupConfig;
use App\Support\Backup\RestoreGuard;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

/** Persistent, isolated fixture; no PHPUnit migration/teardown wrapper. */
final class FixtureBuilder
{
    private User $manager;

    private User $other;

    private User $blocked;

    private Site $source;

    private Site $destination;

    private string $shift;

    private string $destinationShift;

    private string $period;

    private array $images = [];

    public function build(): array
    {
        if (DB::selectOne('SELECT DATABASE() db')->db !== 'marketcrm_b12_source_test' || User::query()->exists()) {
            throw new RuntimeException('B12 fixture requires an empty isolated source schema.');
        }

        return $this->buildRows();
    }

    /** Explicit separate entry point; the B12 default identity remains fixed. */
    public function buildOwnedFull(BackupConfig $config): array
    {
        if ($config->values['profile'] !== 'full' || $config->values['source']['purpose'] !== 'isolated_fixture'
            || config('crm.schema_profile') !== 'full' || User::query()->exists()) {
            throw new RuntimeException('Full warehouse fixture requires an empty owned full source.');
        }
        (new RestoreGuard)->identity(DB::connection()->getPdo(), $config, 'source');

        return $this->buildRows();
    }

    /** Explicit owned core fixture; legacy build() remains fixed to its B12 source. */
    public function buildOwnedCore(BackupConfig $config): array
    {
        if ($config->values['profile'] !== 'core' || $config->values['source']['purpose'] !== 'isolated_fixture'
            || config('crm.schema_profile') !== 'core' || User::query()->exists()) {
            throw new RuntimeException('Core warehouse fixture requires an empty owned core source.');
        }
        (new RestoreGuard)->identity(DB::connection()->getPdo(), $config, 'source');

        return $this->buildRows();
    }

    private function buildRows(): array
    {
        (new PermissionSeeder)->run();
        $this->time('2026-11-27T10:00:00.123456Z');
        $this->source = Site::factory()->create(['code' => 'B12_A']);
        $this->destination = Site::factory()->create(['code' => 'B12_B']);
        $this->manager = User::factory()->create(['email' => 'b12.manager@marketcrm.test']);
        $this->manager->roles()->attach(Role::where('code', 'manager')->sole());
        $this->manager->sites()->attach([$this->source->id, $this->destination->id]);
        $this->other = User::factory()->create(['email' => 'b12.other@marketcrm.test']);
        $this->other->roles()->attach(Role::where('code', 'leader')->sole());
        $this->other->sites()->attach($this->destination);
        $this->blocked = User::factory()->create(['email' => 'b12.blocked@marketcrm.test']);
        $main = Product::factory()->create(['code' => 'B12_MAIN']);
        $fifo = Product::factory()->create(['code' => 'B12_FIFO']);
        $purchase = Product::factory()->create(['code' => 'B12_PURCHASE']);
        $productImage = app(StoreProductImage::class)->handle($this->manager, $this->image(), 'b12-image-product');
        $main->update(['image_attachment_id' => $productImage['attachment_id']]);
        foreach (['WASTE_IMAGE', 'STOCK_COUNT_IMAGE', 'STOCK_CONDITION_IMAGE'] as $purpose) {
            $this->images[$purpose] = app(StoreInventoryImage::class)->handle($this->manager, $this->image(), 'b12-image-'.$purpose, $this->source->id, $purpose)['attachment_id'];
        }
        $this->images['PRODUCT_IMAGE'] = $productImage['attachment_id'];
        // Preserve one valid upload without a bound document as well: backup
        // must not silently copy only attachments reachable through documents.
        $this->images['UNBOUND_PRODUCT_IMAGE'] = app(StoreProductImage::class)->handle($this->manager, $this->image(), 'b12-image-unbound-product')['attachment_id'];
        $this->images['GOODS_RECEIPT_IMAGE'] = app(StoreReceiptImage::class)->handle($this->manager, $this->image(), 'b12-image-receipt', $this->source->id)['attachment_id'];
        $this->images['SALE_RETURN_IMAGE'] = app(StoreSaleReturnImage::class)->handle($this->manager, $this->image(), 'b12-image-return', $this->source->id)['attachment_id'];
        $opening = app(Inventory\SaveOpeningBalance::class)->handle($this->manager, 'b12-opening-save', ['site_id' => $this->source->id, 'code' => 'B12_OPEN_A', 'opening_at' => '2026-11-26T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '59',
            'lines' => [['lot_code' => 'B12_MAIN_21', 'product_id' => $main->id, 'qty' => '21', 'condition' => 'SELLABLE', 'origin_received_at' => '2026-11-20T01:00:00Z'],
                ['lot_code' => 'B12_FIFO_OLD', 'product_id' => $fifo->id, 'qty' => '8', 'condition' => 'SELLABLE', 'origin_received_at' => '2026-11-21T01:00:00Z'],
                ['lot_code' => 'B12_FIFO_NEW', 'product_id' => $fifo->id, 'qty' => '30', 'condition' => 'SELLABLE', 'origin_received_at' => '2026-11-22T01:00:00Z']]]);
        app(Inventory\PostOpeningBalance::class)->handle($this->manager, 'b12-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $empty = app(Inventory\SaveOpeningBalance::class)->handle($this->manager, 'b12-empty-save', ['site_id' => $this->destination->id, 'code' => 'B12_OPEN_B', 'opening_at' => '2026-11-26T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '0', 'lines' => []]);
        app(Inventory\PostOpeningBalance::class)->handle($this->manager, 'b12-empty-post', ['opening_balance_id' => $empty['document_id'], 'version' => 1]);
        $this->period = app(Shifts\CreateBusinessPeriod::class)->handle($this->manager, 'b12-period', ['start_date' => '2026-11-27', 'end_date' => '2026-11-28'])['document_id'];
        app(Shifts\ActivateBusinessPeriod::class)->handle($this->manager, 'b12-period-active', ['business_period_id' => $this->period, 'version' => 1]);
        $this->shift = $this->open($this->source, 'b12-shift-a');
        $this->destinationShift = $this->open($this->destination, 'b12-shift-b');
        $lots = Lot::query()->get()->keyBy('lot_code');
        $mainLot = $lots['B12_MAIN_21'];
        $old = $lots['B12_FIFO_OLD'];
        $new = $lots['B12_FIFO_NEW'];
        $saleInput = $this->saleInput($fifo, '12');
        $saleInput['preview_token'] = app(Sales\PreviewSale::class)->handle($this->manager, $saleInput)['preview_token'];
        $sale = app(Sales\PostSale::class)->handle($this->manager, 'b12-fifo-sale', $saleInput);
        $voidInput = $this->saleInput($fifo, '1');
        $voidInput['preview_token'] = app(Sales\PreviewSale::class)->handle($this->manager, $voidInput)['preview_token'];
        $toVoid = app(Sales\PostSale::class)->handle($this->manager, 'b12-void-sale', $voidInput);
        $voidSale = Sale::findOrFail($toVoid['document_id']);
        app(Sales\VoidSale::class)->handle($this->manager, $voidSale->id, 'b12-void', ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift, 'reason' => 'Chưa giao hàng, nhập nhầm', 'confirmed_not_delivered' => true,
            'source_fingerprint' => app(SaleCorrectionState::class)->read($voidSale)['source_fingerprint']]);
        $wasteReason = Reason::factory()->create(['type' => 'WASTE']);
        $adjustReason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $item = Sale::findOrFail($sale['document_id'])->items()->where('lot_id', $old->id)->sole();
        $returnInput = ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách trả hàng hỏng', 'attachment_ids' => [$this->images['SALE_RETURN_IMAGE']],
            'lines' => [['sale_item_id' => $item->id, 'qty' => '2', 'disposition' => 'DESTROY', 'waste_reason_id' => $wasteReason->id]]];
        $returnInput['preview_token'] = app(Sales\PreviewSaleReturn::class)->handle($this->manager, $sale['document_id'], $returnInput)['preview_token'];
        $returned = app(Sales\ReceiveSaleReturn::class)->handle($this->manager, $sale['document_id'], 'b12-return', $returnInput);
        $change = ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift, 'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Kiểm tra chất lượng', 'attachment_ids' => [$this->images['STOCK_CONDITION_IMAGE']],
            'lines' => [['lot_id' => $new->id, 'qty' => '3']]];
        $conditionDocument = app(Inventory\ChangeStockCondition::class)->handle($this->manager, 'b12-hold', $change);
        app(Inventory\ChangeStockCondition::class)->handle($this->manager, 'b12-release', [...$change, 'from_condition' => 'HOLD', 'to_condition' => 'SELLABLE', 'attachment_ids' => [],
            'lines' => [['lot_id' => $new->id, 'qty' => '1']]]);
        $waste = app(Inventory\PostWaste::class)->handle($this->manager, 'b12-waste', ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift, 'attachment_ids' => [$this->images['WASTE_IMAGE']],
            'lines' => [['lot_id' => $new->id, 'condition' => 'HOLD', 'qty' => '1', 'reason_id' => $wasteReason->id]]]);
        $supplier = Supplier::factory()->create();
        $plans = app(PurchasePlanCommands::class);
        $plan = $plans->save($this->manager, 'b12-plan', ['site_id' => $this->source->id, 'code' => 'B12_PLAN', 'supplier_id' => $supplier->id, 'expected_date' => '2026-11-28',
            'lines' => [['product_id' => $purchase->id, 'planned_qty' => '12.350']]]);
        $plans->send($this->manager, $plan['document_id'], 'b12-plan-send', ['site_id' => $this->source->id, 'version' => 1]);
        $sourcePlan = PurchasePlan::findOrFail($plan['document_id']);
        $receipt = app(ReceiveGoods::class)->handle($this->manager, $sourcePlan->id, 'b12-goods', ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift, 'version' => $sourcePlan->version,
            'attachment_ids' => [$this->images['GOODS_RECEIPT_IMAGE']], 'lines' => [['purchase_plan_line_id' => $sourcePlan->lines()->sole()->id, 'accepted_qty' => '12.350']]]);
        $purchased = Lot::where('product_id', $purchase->id)->sole();
        $transfer = $this->dispatch($mainLot, '20', 'main');
        $this->receive($transfer, '20', '21', 'main');
        $count = app(Inventory\BeginStockCount::class)->handle($this->manager, 'b12-count-start', ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift,
            'version' => Shift::findOrFail($this->shift)->version, 'attachment_ids' => [$this->images['STOCK_COUNT_IMAGE']]]);
        $countModel = StockCount::findOrFail($count['document_id']);
        $rows = [];
        foreach ($countModel->lines()->orderBy('line_no')->get() as $line) {
            $rows[] = ['id' => $line->id, 'actual_qty' => $line->lot_id === $mainLot->id && $line->condition === 'SELLABLE' ? '0' : $line->book_qty,
                'new_waste_qty' => '0', 'adjustment_reason_id' => $adjustReason->id];
        }
        app(Inventory\SaveStockCount::class)->handle($this->manager, $countModel->id, 'b12-count-save', ['version' => $countModel->version, 'lines' => $rows]);
        $countModel->refresh();
        app(Inventory\SubmitStockCount::class)->handle($this->manager, $countModel->id, 'b12-count-submit', ['version' => $countModel->version]);
        $countModel->refresh();
        app(Inventory\ApproveStockCount::class)->handle($this->manager, $countModel->id, 'b12-count-approve', ['version' => $countModel->version]);
        $countModel->refresh();
        app(Shifts\CloseShift::class)->handle($this->manager, $this->shift, 'b12-count-close', ['stock_count_id' => $countModel->id, 'stock_count_version' => $countModel->version,
            'version' => Shift::findOrFail($this->shift)->version]);
        $snapshot = ShiftCloseSnapshot::where('shift_id', $this->shift)->sole();
        $correction = InventoryAdjustmentLine::where('lot_id', $mainLot->id)->sole();
        $this->time('2026-11-28T10:00:00.123456Z');
        $this->period = app(Shifts\CreateBusinessPeriod::class)->handle($this->manager, 'b12-period-next', ['start_date' => '2026-11-28', 'end_date' => '2026-11-29'])['document_id'];
        app(Shifts\ActivateBusinessPeriod::class)->handle($this->manager, 'b12-period-next-active', ['business_period_id' => $this->period, 'version' => 1]);
        $this->shift = $this->open($this->source, 'b12-next-a');
        $case = app(Transfers\CreateTransferCompensation::class)->handle($this->manager, $transfer->id, 'b12-comp', ['site_id' => $this->source->id, 'version' => $transfer->fresh()->version, 'code' => 'B12_COMP',
            'discrepancy_id' => TransferDiscrepancy::where('transfer_id', $transfer->id)->where('type', 'EXCESS')->sole()->id, 'qty' => '1', 'mode' => 'COUNT_CORRECTION',
            'correction_of_line_id' => $correction->id, 'receipt_condition' => 'SELLABLE', 'reason' => 'Bù chứng từ xuất thiếu sau khi hai đầu xác minh']);
        foreach (['SOURCE', 'DESTINATION'] as $endpoint) {
            $model = TransferCompensation::findOrFail($case['compensation_id']);
            $facts = app(TransferCompensationFacts::class)->read($transfer->fresh(), $model);
            app(Transfers\ConfirmTransferCompensation::class)->handle($this->manager, $transfer->id, $model->id, 'b12-comp-confirm-'.$endpoint,
                ['site_id' => $endpoint === 'SOURCE' ? $this->source->id : $this->destination->id, 'version' => $model->version, 'basis_fingerprint' => $facts[$endpoint === 'SOURCE' ? 'source_fingerprint' : 'destination_fingerprint'], 'proof_note' => 'Đã kiểm tra lô và cân thực tế']);
        }
        $preview = app(Transfers\PreviewTransferCompensation::class)->handle($this->manager, $transfer->id, $case['compensation_id'], ['site_id' => $this->source->id, 'version' => 1]);
        app(Transfers\ResolveTransferDifference::class)->handle($this->manager, $transfer->id, $case['compensation_id'], 'b12-comp-post', ['site_id' => $this->source->id, 'version' => 1, 'preview_token' => $preview['preview_token']]);
        $partial = $this->dispatch($new, '5', 'partial');
        $this->receive($partial, '4', '4', 'partial', true);
        $resolution = app(Transfers\CreateTransferReturn::class)->handle($this->manager, $partial->id, 'b12-rto', ['version' => $partial->fresh()->version, 'expected_shift_id' => $this->destinationShift,
            'type' => 'RETURN_TO_SOURCE', 'code' => 'B12_RTO', 'transfer_line_id' => $partial->lines()->sole()->id, 'discrepancy_id' => TransferDiscrepancy::where('transfer_id', $partial->id)->where('type', 'SHORT')->sole()->id,
            'qty' => '1', 'handed_over_by' => 'Nhân viên điểm B', 'reason' => 'Trả phần chưa nhận để cân lại nguồn']);
        foreach ([['0.4', 'SELLABLE'], ['0.6', 'HOLD']] as $index => [$qty,$condition]) {
            $resolutionModel = TransferResolution::findOrFail($resolution['resolution_id']);
            app(Transfers\ReceiveTransferReturn::class)->handle($this->manager, $partial->id, $resolutionModel->id, 'b12-rto-receive-'.$index, ['version' => $partial->fresh()->version,
                'resolution_version' => $resolutionModel->version, 'expected_shift_id' => $this->shift, 'receipt_ref' => 'B12_WEIGH_'.$index, 'qty' => $qty, 'condition' => $condition]);
        }
        $pendingTransfer = $this->dispatch($purchased, '2', 'transit');
        $this->time('2026-11-29T10:00:00.123456Z');
        $v1 = $this->price($mainLot, '10000', 'v1');
        $this->time('2026-11-30T10:00:00.123456Z');
        $v2 = $this->price($mainLot, '12000', 'v2');
        app(LotValuationProcessor::class)->handle($v2['valuation_request_id']);
        $pendingPrice = $this->price($new, '0', 'zero');
        $export = app(ReportExportService::class)->create($this->manager, 'stock', 'b12-export', ['site_ids' => [$this->source->id, $this->destination->id], 'include_costs' => true,
            'as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), 'cost_as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z')]);
        $exportModel = ReportExport::findOrFail($export['export_id']);
        $actors = [$this->token($this->manager, 'manager'), $this->token($this->other, 'other'), $this->token($this->blocked, 'blocked')];
        $device = $this->manager->authDevices()->latest('created_at')->firstOrFail();
        $fid = 'b12-fixture-'.Str::random(40);
        $installation = app(RegisterPushInstallation::class)->register($this->manager, $device, (string) Str::uuid(), ['fid' => $fid, 'platform' => 'android', 'permission_status' => 'authorized']);
        app(LotCostReminders::class)->run();
        $dispatched = NotificationEvent::query()->where('type', 'lot-cost.overdue')->whereJsonContains('recipient_ids', $this->manager->id)->firstOrFail();
        app(DispatchNotificationEvent::class)->dispatch($dispatched->id);
        if (DB::table('notification_deliveries')->count() < 1) {
            throw new RuntimeException('B12 fixture requires a real pending delivery.');
        }
        $expired = NotificationEvent::query()->where('status', 'PENDING')->firstOrFail();
        $expired->update(['status' => 'PROCESSING', 'lease_token' => (string) Str::uuid(), 'lease_until' => app(Clock::class)->now()->modify('-1 second')]);
        $pendingRequest = LotValuationRequest::findOrFail($pendingPrice['valuation_request_id']);
        $pendingRequest->update(['status' => 'RUNNING', 'lease_token' => (string) Str::uuid(), 'lease_until' => app(Clock::class)->now()->modify('-1 second')]);
        $documents = [];
        foreach ([['SALE', $sale['document_id'], '/api/v1/sales/'], ['RETURN', $returned['document_id'], '/api/v1/returns/'], ['GOODS_RECEIPT', $receipt['document_id'], '/api/v1/goods-receipts/'],
            ['STOCK_COUNT', $countModel->id, '/api/v1/stock-counts/'], ['WASTE', $waste['document_id'], '/api/v1/waste-documents/'], ['CONDITION', $conditionDocument['document_id'], '/api/v1/inventory/condition-changes/']] as [$type,$id,$path]) {
            $documents[] = ['type' => $type, 'id' => $id, 'api_path' => $path.$id, 'allowed_actor_id' => $this->manager->id, 'denied_actor_id' => $this->other->id];
        }
        $files = [];
        foreach ($this->images as $id) {
            $attachment = Attachment::findOrFail($id);
            $purpose = $attachment->purpose;
            $segment = match ($purpose) {
                'PRODUCT_IMAGE' => 'attachments','GOODS_RECEIPT_IMAGE' => 'receipt-images','SALE_RETURN_IMAGE' => 'sale-return-images','WASTE_IMAGE' => 'waste-images','STOCK_COUNT_IMAGE' => 'stock-count-images','STOCK_CONDITION_IMAGE' => 'stock-condition-images'
            };
            $files[] = ['id' => $id, 'purpose' => $purpose, 'sha256' => hash_file('sha256', Storage::disk('local')->path($attachment->path)), 'size' => $attachment->size, 'path' => $attachment->path,
                'api_path' => '/api/v1/'.$segment.'/'.$id, 'allowed_actor_id' => $this->manager->id, 'denied_actor_id' => $this->blocked->id];
        }
        $frozen = [];
        foreach ([['shift_close_snapshots', $snapshot->id], ['inventory_adjustment_lines', $correction->id]] as [$table,$id]) {
            $frozen[] = ['table' => $table, 'id' => $id, 'sha256' => FixtureManifest::digest((array) DB::table($table)->where('id', $id)->first())];
        }
        $inventory = [];
        foreach ([[$this->source->id, 'SITE', $mainLot->id, 'SELLABLE', '0.000'], [$this->destination->id, 'SITE', $mainLot->id, 'SELLABLE', '21.000'],
            [$this->source->id, 'SITE', $old->id, 'SELLABLE', '0.000'], [$this->source->id, 'SITE', $old->id, 'HOLD', '0.000'],
            [$this->source->id, 'SITE', $new->id, 'SELLABLE', '19.400'], [$this->source->id, 'SITE', $new->id, 'HOLD', '1.600'], [$this->destination->id, 'SITE', $new->id, 'SELLABLE', '4.000'],
            [$this->source->id, 'SITE', $purchased->id, 'SELLABLE', '10.350'], [null, 'TRANSIT', $purchased->id, 'SELLABLE', '2.000']] as [$site,$type,$lot,$condition,$qty]) {
            $inventory[] = ['site_id' => $site, 'location_type' => $type, 'lot_id' => $lot, 'condition' => $condition, 'qty' => $qty];
        }

        return FixtureManifest::validate(['format_version' => 1, 'kind' => 'B12_APPLICATION_FIXTURE', 'fixture_id' => (string) Str::uuid(), 'clock_now' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'),
            'site_ids' => ['source' => $this->source->id, 'destination' => $this->destination->id], 'actors' => $actors, 'attachments' => $files, 'documents' => $documents, 'expected_inventory' => $inventory, 'frozen' => $frozen,
            'replay' => ['actor_id' => $this->manager->id, 'operation' => Sales\PostSale::OPERATION, 'request_key' => 'b12-fifo-sale', 'input_encrypted' => Crypt::encryptString(json_encode($saleInput, JSON_THROW_ON_ERROR)),
                'result_sha256' => app(CanonicalPayload::class)->hash($sale), 'source_document_id' => $sale['document_id']],
            'export' => ['id' => $exportModel->id, 'owner_actor_id' => $this->manager->id, 'denied_actor_id' => $this->other->id, 'sha256' => $exportModel->sha256, 'size' => $exportModel->size],
            'valuation' => ['request_ids' => [$v1['valuation_request_id'], $v2['valuation_request_id'], $pendingPrice['valuation_request_id']], 'lot_id' => $mainLot->id, 'current_cost_version_id' => $v2['cost_version_id'],
                'cost_markers' => ['before' => '2026-11-28T10:00:00.123456Z', 'v1' => $v1['recorded_at'], 'v2' => $v2['recorded_at']]],
            'notifications' => ['event_ids' => NotificationEvent::query()->pluck('id')->all(), 'expired_event_id' => $expired->id],
            'crypto' => ['installation_id' => $installation['installation_id'], 'fid_hash' => hash('sha256', $fid)]]);
    }

    private function time(string $value): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable($value)));
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->image('b12-proof.png', 32, 32);
    }

    private function open(Site $site, string $key): string
    {
        return app(Shifts\OpenShift::class)->handle($this->manager, $key, ['site_id' => $site->id, 'business_period_id' => $this->period])['document_id'];
    }

    private function saleInput(Product $product, string $qty): array
    {
        return ['site_id' => $this->source->id, 'expected_shift_id' => $this->shift, 'sale_kind' => 'RETAIL', 'customer_id' => null, 'groups' => [['product_id' => $product->id, 'total_qty' => $qty, 'unit_price' => '15000']]];
    }

    private function dispatch(Lot $lot, string $qty, string $key): Transfer
    {
        $id = app(Transfers\CreateTransfer::class)->handle($this->manager, 'b12-transfer-'.$key, ['source_site_id' => $this->source->id, 'destination_site_id' => $this->destination->id, 'lines' => [['lot_id' => $lot->id, 'qty' => $qty]]])['document_id'];
        $transfer = Transfer::findOrFail($id);
        $input = ['version' => $transfer->version, 'expected_shift_id' => $this->shift];
        $input['preview_token'] = app(Transfers\PreviewDispatch::class)->handle($this->manager, $id, $input)['preview_token'];
        app(Transfers\DispatchTransfer::class)->handle($this->manager, $id, 'b12-dispatch-'.$key, $input);

        return $transfer->fresh();
    }

    private function receive(Transfer $transfer, string $accepted, string $declared, string $key, bool $complete = true): void
    {
        $line = ['transfer_line_id' => $transfer->lines()->sole()->id, 'declared_qty' => $declared, 'allocations' => [['condition' => 'SELLABLE', 'qty' => $accepted]]];
        if ($declared !== $accepted) {
            $line += ['observed_location' => 'Khu giữ riêng B12', 'reason' => 'Cân thừa cần xác minh nguồn'];
        }
        $input = ['version' => $transfer->fresh()->version, 'expected_shift_id' => $this->destinationShift, 'receipt_ref' => 'B12_'.$key, 'inspection_completed' => $complete,
            'notes' => $complete ? 'Da kiem xong so hang hien co; phan thieu giu cho doi soat.' : null, 'lines' => [$line]];
        $input['preview_token'] = app(Transfers\PreviewTransferReceipt::class)->handle($this->manager, $transfer->id, $input)['preview_token'];
        app(Transfers\ReceiveTransfer::class)->handle($this->manager, $transfer->id, 'b12-receive-'.$key, $input);
    }

    private function price(Lot $lot, string $cost, string $key): array
    {
        return app(Inventory\PostLotCostVersion::class)->handle($this->manager, $lot->id, 'b12-price-'.$key, ['site_id' => $this->source->id, 'version' => $lot->fresh()->version, 'unit_cost' => $cost, 'reason' => 'Đã đối chiếu giá B12']);
    }

    private function token(User $user, string $role): array
    {
        $expires = app(Clock::class)->now()->modify('+30 days');
        $token = $user->createToken('B12 fixture', ['*'], $expires);
        $user->authDevices()->create(['token_id' => $token->accessToken->id, 'name' => 'B12 fixture', 'platform' => 'android', 'expires_at' => $expires]);

        return ['id' => $user->id, 'role' => $role, 'token_encrypted' => Crypt::encryptString($token->plainTextToken)];
    }
}

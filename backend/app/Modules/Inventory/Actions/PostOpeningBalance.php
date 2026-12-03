<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceLine;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Data\OpeningBalanceData;
use App\Modules\Inventory\InventoryAccess;
use App\Modules\Inventory\OpeningCatalog;
use App\Modules\Inventory\Services\LotValuationRequests;
use App\Support\Clock\BusinessCalendar;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class PostOpeningBalance
{
    public function __construct(private CommandRunner $commands, private Access $access, private InventoryAccess $reads,
        private PostStockEvent $stock, private AuditWriter $audit, private Clock $clock, private BusinessCalendar $calendar, private OpeningCatalog $catalog, private LotValuationRequests $valuations) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['opening_balance_id', 'version'], true)) {
                throw ValidationException::withMessages([$field => 'Trường dữ liệu không được hỗ trợ.']);
            }
        }
        $validated = Validator::make($input, ['opening_balance_id' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1']])->validate();
        if (! is_int($validated['version']) && (! is_string($validated['version']) || ! ctype_digit($validated['version']))) {
            throw ValidationException::withMessages(['version' => 'Phiên bản phải là số nguyên.']);
        }
        $source = OpeningBalance::query()->whereKey($validated['opening_balance_id'])->firstOrFail();
        $context = new CommandContext($actor->id, 'inventory.opening.post', $requestKey, $source->site_id);
        try {
            return $this->commands->run($context, ['opening_balance_id' => $source->id, 'version' => (int) $validated['version']], function () use ($actor, $source, $validated, $context): array {
                $this->access->authorize($actor, 'opening-balances.manage', $source->site_id);
                $site = Site::query()->lockForUpdate()->findOrFail($source->site_id);
                $document = OpeningBalance::query()->lockForUpdate()->findOrFail($source->id);
                if (! $site->is_active || $site->opening_status === 'READY_TO_OPERATE') {
                    throw new DomainError('OPENING_NOT_ALLOWED', 'Điểm đã vận hành hoặc ngừng dùng; không thể ghi thêm tồn đầu.', 409);
                }
                if ($document->status !== 'DRAFT' || $document->version !== (int) $validated['version'] || $document->site_id !== $site->id) {
                    throw new DomainError('OPENING_VERSION_CONFLICT', 'Chứng từ đã đổi phiên bản hoặc đã ghi sổ. Hãy đọc lại trước khi xác nhận.', 409);
                }
                $draftLines = [];
                foreach ($document->draft_lines ?? [] as $line) {
                    unset($line['fifo_date_estimated']);
                    $draftLines[] = $line;
                }
                $data = OpeningBalanceData::from(['site_id' => $document->site_id, 'code' => $document->code,
                    'opening_at' => $document->opening_at->format('Y-m-d\TH:i:s.u\Z'), 'lines' => $draftLines,
                    'counted_total_qty' => $document->counted_total_qty, 'count_confirmed' => $document->count_confirmed,
                    'notes' => $document->notes, 'version' => $document->version], false, $this->clock);
                $this->catalog->assertActiveNewLots($data->lines);
                if (! $data->countConfirmed || $data->countedTotalQty === null || $data->countedTotalQty !== $data->totalQty || $document->total_qty !== $data->totalQty) {
                    throw new DomainError('OPENING_COUNT_NOT_CONFIRMED', 'Cần xác nhận số cân đối chiếu đúng tổng các dòng trước khi ghi sổ.', 409);
                }
                foreach ($data->lines as $line) {
                    if (($line['unit_cost'] ?? null) !== null || ($line['cost_due_date'] ?? null) !== null) {
                        $this->access->authorize($actor, 'costs.manage', $site->id);
                    }
                }
                $location = StockLocation::query()->firstOrCreate(['site_id' => $site->id], ['type' => 'SITE']);
                $location = StockLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
                $sharedIds = array_values(array_unique(array_filter(array_column($data->lines, 'lot_id'))));
                $sharedLots = Lot::query()->whereIn('id', $sharedIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $document->forceFill(['status' => 'POSTED', 'posted_by' => $actor->id, 'posted_at' => $this->clock->now(), 'version' => $document->version + 1])->save();
                $newLots = [];
                $movements = [];
                foreach ($data->lines as $index => $line) {
                    if ($line['lot_id'] !== null) {
                        $lot = $sharedLots->get($line['lot_id']);
                        $origin = $lot?->openingBalance;
                        if (! $lot || $lot->origin_type !== 'OPENING' || ! $origin || $origin->status !== 'POSTED') {
                            throw ValidationException::withMessages(['lines.'.$index.'.lot_id' => 'Chỉ dùng chung lô tồn đầu có nguồn đã ghi sổ.']);
                        }
                        $this->reads->opening($actor, $origin);
                    } else {
                        $lot = $newLots[$line['lot_code']] ?? null;
                        if (! $lot) {
                            $lot = Lot::query()->create(['lot_code' => $line['lot_code'], 'product_id' => $line['product_id'], 'origin_type' => 'OPENING',
                                'opening_balance_id' => $document->id, 'opening_source_ref' => $document->code, 'supplier_id' => $line['supplier_id'],
                                'origin_received_at' => $line['origin_received_at'], 'fifo_at' => $line['fifo_at'],
                                'fifo_date_estimated' => $line['fifo_date_estimated'], 'fifo_estimation_reason' => $line['fifo_estimation_reason'],
                                'original_qty' => '0.000', 'received_local_date' => $line['origin_received_at'] !== null ? $this->calendar->localDate(new DateTimeImmutable($line['origin_received_at'])) : null,
                                'cost_due_timezone' => config('crm.business_timezone'), 'cost_due_days_applied' => null, 'cost_due_date' => $line['cost_due_date'],
                                'cost_status' => 'PENDING', 'version' => 1]);
                            if ($line['unit_cost'] !== null) {
                                $cost = LotCostVersion::query()->create(['lot_id' => $lot->id, 'unit_cost' => $line['unit_cost'], 'version' => 1,
                                    'recorded_by' => $actor->id, 'recorded_at' => $this->clock->now(), 'reason' => 'Giá xác nhận tại tồn đầu '.$document->code]);
                                $lot->forceFill(['current_cost_version_id' => $cost->id, 'cost_status' => 'KNOWN'])->save();
                                $this->valuations->recordWithinTransaction($lot, $cost);
                            }
                            $newLots[$line['lot_code']] = $lot;
                        }
                    }
                    try {
                        $lot->forceFill(['original_qty' => Quantity::of($lot->original_qty)->plus(Quantity::of($line['qty']))->toString(),
                            'version' => $line['lot_id'] !== null ? $lot->version + 1 : $lot->version])->save();
                    } catch (OverflowException) {
                        throw ValidationException::withMessages(['lines.'.$index.'.qty' => 'Tổng lượng lô dùng chung vượt giới hạn lưu.']);
                    }
                    OpeningBalanceLine::query()->create(['opening_balance_id' => $document->id, 'line_no' => $index + 1,
                        'lot_id' => $lot->id, 'condition' => $line['condition'], 'qty' => $line['qty'],
                        'unit_cost' => $lot->currentCostVersion?->unit_cost, 'notes' => $line['notes']]);
                    $movements[] = ['site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => $lot->id,
                        'condition' => $line['condition'], 'qty_delta' => $line['qty'], 'shift_id' => null, 'business_period_id' => null];
                }
                $event = $this->stock->post($actor, 'OPENING', 'OPENING', $document->id, $context->requestKey, $movements);
                $site->forceFill(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => $this->clock->now(), 'version' => $site->version + 1])->save();
                $result = ['document_id' => $document->id, 'status' => 'POSTED', 'version' => $document->version, 'total_qty' => $document->total_qty,
                    'stock_event_id' => $event->id, 'shift_id' => null, 'business_period_id' => null, 'posted_at' => $this->clock->now()->format('Y-m-d\TH:i:s.u\Z')];
                $this->audit->record($context, 'inventory.opening.posted', after: $result, documentId: $document->id);

                return $result;
            }, function (array $result) use ($actor): void {
                $this->reads->opening($actor, OpeningBalance::query()->whereKey($result['document_id'])->firstOrFail());
            });
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), 'lots_lot_code_unique')) {
                throw ValidationException::withMessages(['lines' => 'Mã lô đã tồn tại. Nếu là cùng lô gốc, hãy chọn lô dùng chung thay vì tạo mã mới.']);
            }
            throw $exception;
        }
    }
}

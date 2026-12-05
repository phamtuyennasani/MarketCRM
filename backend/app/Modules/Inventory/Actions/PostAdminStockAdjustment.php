<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\AdminStockAdjustment;
use App\Models\AdminStockAdjustmentLine;
use App\Models\Lot;
use App\Models\Reason;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Identity\StaffSitePolicy;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

/**
 * Independent office Admin stock adjustment with lot allocation, mandatory reason & notes,
 * version/balance concurrency checks, immutable document history, and ledger posting.
 */
final class PostAdminStockAdjustment
{
    public const string OPERATION = 'inventory.admin-adjustment.post';

    public function __construct(
        private CommandRunner $commands,
        private Access $access,
        private StaffSitePolicy $staffSitePolicy,
        private PostStockEvent $stock,
        private AuditWriter $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $data = $this->validate($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        try {
            return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
                if ($this->staffSitePolicy->requiresSingleSiteForUser($actor)) {
                    throw new AuthorizationException('Tài khoản nhân viên sạp không được lập chứng từ điều chỉnh tồn quản trị.');
                }
                $this->access->authorize($actor, 'inventory.adjust', $data['site_id']);
                $site = Site::query()->whereKey($data['site_id'])->lockForUpdate()->firstOrFail();
                if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
                    throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm bán chưa sẵn sàng ghi nhận điều chỉnh tồn.');
                }
                if (Shift::query()->where('site_id', $site->id)->where('status', 'COUNTING')->lockForUpdate()->exists()) {
                    throw new DomainError('SITE_COUNTING_IN_PROGRESS', 'Sạp đang có phiên kiểm kê chưa hoàn tất; không thể điều chỉnh tồn lúc này.', 409);
                }
                if ($data['reason_id'] !== null) {
                    $reason = Reason::query()->whereKey($data['reason_id'])->first();
                    if (! $reason || ! $reason->is_active || $reason->type !== 'ADJUSTMENT') {
                        throw ValidationException::withMessages(['reason_id' => 'Lý do điều chỉnh không hợp lệ hoặc đã ngừng hoạt động.']);
                    }
                }
                if ($data['reference_adjustment_id'] !== null) {
                    $ref = AdminStockAdjustment::query()->whereKey($data['reference_adjustment_id'])->where('site_id', $site->id)->first();
                    if (! $ref) {
                        throw ValidationException::withMessages(['reference_adjustment_id' => 'Chứng từ tham chiếu không tồn tại tại sạp này.']);
                    }
                }

                $location = StockLocation::query()->firstOrCreate(['site_id' => $site->id], ['type' => 'SITE']);
                $location = StockLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();

                $lotIds = array_values(array_unique(array_column($data['lines'], 'lot_id')));
                sort($lotIds, SORT_STRING);
                $lots = Lot::query()->whereIn('id', $lotIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                if ($lots->count() !== count($lotIds)) {
                    throw ValidationException::withMessages(['lines' => 'Có lô không tồn tại trong hệ thống.']);
                }

                $lockKeys = [];
                foreach ($data['lines'] as $line) {
                    $lockKeys[$line['lot_id'].'|'.$line['condition']] = [$line['lot_id'], $line['condition']];
                }
                ksort($lockKeys, SORT_STRING);
                $balances = [];
                foreach ($lockKeys as $key => [$lotId, $condition]) {
                    $balances[$key] = StockBalance::query()
                        ->where('location_id', $location->id)
                        ->where('lot_id', $lotId)
                        ->where('condition', $condition)
                        ->lockForUpdate()
                        ->first();
                }

                $preparedLines = [];
                $movements = [];
                foreach ($data['lines'] as $index => $line) {
                    $lot = $lots->get($line['lot_id']);
                    if (! $lot || ! $this->lotBelongsToSite($lot->id, $site->id)) {
                        throw ValidationException::withMessages(['lines.'.$index.'.lot_id' => 'Lô không thuộc sạp này; không được dùng điều chỉnh tồn để chuyển hàng giữa sạp.']);
                    }
                    $key = $line['lot_id'].'|'.$line['condition'];
                    $balance = $balances[$key];
                    $qtyBefore = Quantity::of($balance->qty ?? '0.000');
                    $versionBefore = $balance ? (int) $balance->version : 0;

                    if ($qtyBefore->compareTo(Quantity::of($line['expected_qty_before'])) !== 0) {
                        throw new DomainError('STOCK_BALANCE_CHANGED', 'Tồn kho hiện tại đã thay đổi so với lúc xem. Vui lòng đọc lại trước khi xác nhận.', 409, [
                            'line_no' => $index + 1, 'current_qty' => $qtyBefore->toString(),
                        ]);
                    }
                    if ($versionBefore !== $line['expected_balance_version']) {
                        throw new DomainError('STOCK_BALANCE_VERSION_CONFLICT', 'Phiên bản tồn kho của lô đã thay đổi. Vui lòng đọc lại trước khi xác nhận.', 409, [
                            'line_no' => $index + 1, 'current_version' => $versionBefore,
                        ]);
                    }

                    if ($line['target_qty'] !== null) {
                        $qtyAfter = Quantity::of($line['target_qty']);
                        $qtyDelta = $qtyAfter->minus($qtyBefore);
                    } else {
                        $qtyDelta = Quantity::of($line['qty_delta']);
                        $qtyAfter = $qtyBefore->plus($qtyDelta);
                    }

                    if ($qtyDelta->isZero()) {
                        throw ValidationException::withMessages(['lines.'.$index => 'Chênh lệch điều chỉnh phải khác 0.']);
                    }
                    if ($qtyAfter->isNegative()) {
                        throw new DomainError('STOCK_INSUFFICIENT', 'Không cho phép điều chỉnh làm âm tồn kho của lô.', 409, [
                            'line_no' => $index + 1, 'qty_before' => $qtyBefore->toString(),
                        ]);
                    }
                    if ($qtyDelta->isPositive() && $line['source_basis'] === null) {
                        throw ValidationException::withMessages(['lines.'.$index.'.source_basis' => 'Điều chỉnh tăng tồn bắt buộc ghi rõ căn cứ nguồn.']);
                    }

                    $preparedLines[] = [
                        'line_no' => $index + 1,
                        'lot_id' => $lot->id,
                        'product_id' => $lot->product_id,
                        'condition' => $line['condition'],
                        'qty_before' => $qtyBefore->toString(),
                        'qty_delta' => $qtyDelta->toString(),
                        'qty_after' => $qtyAfter->toString(),
                        'lot_balance_version_before' => $versionBefore,
                        'source_basis' => $line['source_basis'],
                        'notes' => $line['notes'],
                    ];
                    $movements[] = [
                        'site_id' => $site->id,
                        'location_id' => $location->id,
                        'lot_id' => $lot->id,
                        'condition' => $line['condition'],
                        'qty_delta' => $qtyDelta->toString(),
                        'shift_id' => null,
                        'business_period_id' => null,
                    ];
                }

                $now = $this->clock->now();
                $code = $data['code'] ?? 'DC-'.$now->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12));
                $adjustment = AdminStockAdjustment::query()->create([
                    'code' => $code,
                    'site_id' => $site->id,
                    'reason_id' => $data['reason_id'],
                    'reason_text' => $data['reason_text'],
                    'notes' => $data['notes'],
                    'reference_adjustment_id' => $data['reference_adjustment_id'],
                    'status' => 'POSTED',
                    'version' => 1,
                    'posted_by' => $actor->id,
                    'posted_at' => $now,
                ]);
                foreach ($preparedLines as $row) {
                    AdminStockAdjustmentLine::query()->create([
                        'admin_stock_adjustment_id' => $adjustment->id,
                        'site_id' => $site->id,
                        ...$row,
                    ]);
                }

                $event = $this->stock->post($actor, 'ADMIN_STOCK_ADJUSTMENT', 'ADMIN_STOCK_ADJUSTMENT', $adjustment->id, $context->requestKey, $movements);
                $result = [
                    'document_id' => $adjustment->id,
                    'code' => $adjustment->code,
                    'site_id' => $site->id,
                    'status' => 'POSTED',
                    'version' => 1,
                    'reference_adjustment_id' => $adjustment->reference_adjustment_id,
                    'stock_event_id' => $event->id,
                    'posted_by' => $actor->id,
                    'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'),
                    'lines' => $preparedLines,
                ];
                $this->audit->record($context, self::OPERATION, after: $result, documentId: $adjustment->id);

                return $result;
            }, fn (array $result) => $this->access->authorize($actor, 'stock.view', $result['site_id']));
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'admin_stock_adjustments_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã phiếu điều chỉnh tồn đã tồn tại.']);
            }
            throw $error;
        }
    }

    private function lotBelongsToSite(string $lotId, string $siteId): bool
    {
        return DB::table('stock_movements')
            ->where('location_type', 'SITE')->where('site_id', $siteId)->where('lot_id', $lotId)->exists()
            || DB::table('stock_balances as b')
                ->join('stock_locations as l', 'l.id', '=', 'b.location_id')
                ->where('l.type', 'SITE')->where('l.site_id', $siteId)->where('b.lot_id', $lotId)->exists();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        $allowed = ['site_id', 'code', 'reason_id', 'reason_text', 'notes', 'reference_adjustment_id', 'lines'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'code' => ['nullable', 'string', 'max:60', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D'],
            'reason_id' => ['nullable', 'uuid'],
            'reason_text' => ['required', 'string', 'min:3', 'max:500'],
            'notes' => ['required', 'string', 'min:3', 'max:5000'],
            'reference_adjustment_id' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
        ])->validate();
        $reasonText = trim($values['reason_text']);
        $notes = trim($values['notes']);
        if ($reasonText === '') {
            throw ValidationException::withMessages(['reason_text' => 'Lý do điều chỉnh là bắt buộc.']);
        }
        if ($notes === '') {
            throw ValidationException::withMessages(['notes' => 'Ghi chú điều chỉnh là bắt buộc.']);
        }
        $lines = [];
        $seen = [];
        foreach ($values['lines'] as $index => $raw) {
            $prefix = 'lines.'.$index.'.';
            if (! is_array($raw) || array_diff(array_keys($raw), ['lot_id', 'condition', 'qty_delta', 'target_qty', 'expected_qty_before', 'expected_balance_version', 'source_basis', 'notes']) !== []) {
                throw ValidationException::withMessages(['lines.'.$index => 'Dòng điều chỉnh chứa trường không được phép.']);
            }
            try {
                $line = Validator::make($raw, [
                    'lot_id' => ['required', 'uuid'],
                    'condition' => ['sometimes', Rule::in(['SELLABLE', 'HOLD'])],
                    'qty_delta' => ['nullable', 'string'],
                    'target_qty' => ['nullable', 'string'],
                    'expected_qty_before' => ['required', 'string'],
                    'expected_balance_version' => ['required', 'integer', 'min:0'],
                    'source_basis' => ['nullable', 'string', 'max:500'],
                    'notes' => ['nullable', 'string', 'max:1000'],
                ])->validate();
            } catch (ValidationException $error) {
                $errors = [];
                foreach ($error->errors() as $field => $messages) {
                    $errors[$prefix.$field] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
            $hasDelta = isset($line['qty_delta']) && $line['qty_delta'] !== '';
            $hasTarget = isset($line['target_qty']) && $line['target_qty'] !== '';
            if ($hasDelta === $hasTarget) {
                throw ValidationException::withMessages(['lines.'.$index => 'Mỗi dòng phải truyền đúng một trong hai trường qty_delta hoặc target_qty.']);
            }
            $condition = $line['condition'] ?? 'SELLABLE';
            $key = $line['lot_id'].'|'.$condition;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([$prefix.'lot_id' => 'Trùng cặp lô và trạng thái trong cùng phiếu điều chỉnh.']);
            }
            $seen[$key] = true;
            $delta = $hasDelta ? $this->signedQty($line['qty_delta'], $prefix.'qty_delta') : null;
            $target = $hasTarget ? $this->nonNegativeQty($line['target_qty'], $prefix.'target_qty') : null;
            $expectedBefore = $this->nonNegativeQty($line['expected_qty_before'], $prefix.'expected_qty_before');
            $basis = isset($line['source_basis']) && trim($line['source_basis']) !== '' ? trim($line['source_basis']) : null;
            $lineNotes = isset($line['notes']) && trim($line['notes']) !== '' ? trim($line['notes']) : null;
            $lines[] = [
                'lot_id' => $line['lot_id'],
                'condition' => $condition,
                'qty_delta' => $delta,
                'target_qty' => $target,
                'expected_qty_before' => $expectedBefore,
                'expected_balance_version' => (int) $line['expected_balance_version'],
                'source_basis' => $basis,
                'notes' => $lineNotes,
            ];
        }

        return [
            'site_id' => $values['site_id'],
            'code' => isset($values['code']) ? strtoupper($values['code']) : null,
            'reason_id' => $values['reason_id'] ?? null,
            'reason_text' => $reasonText,
            'notes' => $notes,
            'reference_adjustment_id' => $values['reference_adjustment_id'] ?? null,
            'lines' => $lines,
        ];
    }

    private function signedQty(string $value, string $field): string
    {
        try {
            $qty = Quantity::of($value);
            if ($qty->isZero()) {
                throw new InvalidArgumentException;
            }

            return $qty->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Số chênh lệch phải là chuỗi decimal khác 0, tối đa 3 số lẻ.']);
        }
    }

    private function nonNegativeQty(string $value, string $field): string
    {
        try {
            $qty = Quantity::of($value);
            if ($qty->isNegative()) {
                throw new InvalidArgumentException;
            }

            return $qty->toString();
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages([$field => 'Số tồn phải là chuỗi decimal không âm, tối đa 3 số lẻ.']);
        }
    }
}

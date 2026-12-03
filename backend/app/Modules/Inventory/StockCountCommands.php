<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Models\Reason;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Data\StockCountData;
use App\Modules\Inventory\Notifications\StockCountNotifications;
use App\Modules\Inventory\Services\CloseStockCount;
use App\Modules\Inventory\Services\CountMath;
use App\Modules\Inventory\Services\StockCountBook;
use App\Modules\Inventory\Services\StockCountObservations;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class StockCountCommands
{
    public function __construct(private CommandRunner $commands, private Access $access, private StockCountAccess $reads,
        private StockCountBook $book, private CountMath $math, private CloseStockCount $posting, private StockCountObservations $observations,
        private InventoryAttachments $attachments, private StockCountNotifications $notifications, private AuditWriter $audit, private Clock $clock, private ShiftCashLifecycle $cashLifecycle) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function begin(User $actor, string $key, array $input): array
    {
        $data = StockCountData::begin($input);
        $context = new CommandContext($actor->id, 'inventory.stock-count.begin', $key, $data['site_id']);

        return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
            $this->reads->site($actor, $data['site_id']);
            $this->access->authorize($actor, 'inventory.count', $data['site_id']);
            $shift = $this->lockShift($data['site_id'], $data['expected_shift_id'], 'OPEN');
            $this->version($shift->version, $data['version'], 'SHIFT_VERSION_CONFLICT');
            $cashCutoff = $this->cashLifecycle->prepareBegin($actor, $shift);
            $shift->fill(['status' => 'COUNTING', 'version' => $shift->version + 1])->save();
            try {
                $capture = $this->book->capture($shift);
            } catch (OverflowException) {
                throw ValidationException::withMessages(['site_id' => 'Tổng lượng hoặc doanh thu của mốc kiểm kê vượt giới hạn lưu.']);
            }
            $now = $this->clock->now();
            $count = StockCount::query()->create(['code' => 'KK-'.$now->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12)),
                'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
                'status' => 'DRAFT', 'version' => 1, 'created_by' => $actor->id, 'started_at' => $now, 'cutoff_at' => $now,
                'source_manifest' => $capture['source_manifest'], 'cutoff_totals' => $capture['cutoff_totals'],
                'cutoff_total_qty' => $capture['cutoff_total_qty'], 'cutoff_sales_qty' => $capture['cutoff_sales_qty'],
                'cutoff_sales_amount' => $capture['cutoff_sales_amount'], 'cutoff_fingerprint' => $capture['cutoff_fingerprint'], 'attachment_ids' => $data['attachment_ids']]);
            foreach ($capture['lines'] as $line) {
                StockCountLine::query()->create([...$line, 'stock_count_id' => $count->id, 'actual_qty' => null, 'new_waste_qty' => '0.000']);
            }
            $this->observations->initialize($count);
            $this->attachments->claim($actor, $shift->site_id, InventoryAttachments::STOCK_COUNT_IMAGE, $data['attachment_ids'], 'STOCK_COUNT', $count->id);
            $result = $this->cashLifecycle->begin($actor, $shift, $count, $cashCutoff, $context, $data, $this->result($count, $shift));
            $this->audit->record($context, 'inventory.stock-count.begun', after: $result, documentId: $count->id);

            return $result;
        }, fn (array $result) => $this->reads->count($actor, StockCount::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function change(User $actor, string $id, string $key, array $input, string $verb): array
    {
        Validator::make(['stock_count_id' => $id], ['stock_count_id' => ['required', 'uuid']])->validate();
        $permissions = ['save' => 'inventory.count', 'submit' => 'shifts.close.request', 'approve' => 'inventory.adjust',
            'return' => 'inventory.adjust', 'cancel' => 'inventory.count'];
        if (! isset($permissions[$verb])) {
            throw new InvalidArgumentException('Unsupported count transition.');
        }
        $data = $verb === 'save' ? StockCountData::save($input) : StockCountData::transition($input, $verb === 'return');
        $lineUpdates = $data['lines'] ?? [];
        $returnReason = $data['reason'] ?? null;
        $scope = StockCount::query()->findOrFail($id);
        $context = new CommandContext($actor->id, 'inventory.stock-count.'.$verb, $key, $scope->site_id);

        return $this->commands->run($context, ['stock_count_id' => $id, 'data' => $data], function () use ($actor, $id, $data, $lineUpdates, $returnReason, $verb, $permissions, $context, $scope): array {
            $this->reads->site($actor, $scope->site_id);
            $this->access->authorize($actor, $permissions[$verb], $scope->site_id);
            $shift = $this->lockShift($scope->site_id, $scope->shift_id, 'COUNTING');
            $count = StockCount::query()->whereKey($id)->where('shift_id', $shift->id)->where('site_id', $shift->site_id)->lockForUpdate()->firstOrFail();
            $this->cashLifecycle->assertChange($actor, $shift, $count, $verb);
            $this->version($count->version, $data['version'], 'STOCK_COUNT_VERSION_CONFLICT');
            $before = ['status' => $count->status, 'version' => $count->version];
            $allowedState = in_array($verb, ['save', 'submit', 'cancel'], true) ? 'DRAFT' : 'SUBMITTED';
            if ($count->status !== $allowedState) {
                throw new DomainError('STOCK_COUNT_STATE_INVALID', 'Trạng thái kiểm kê đã thay đổi. Hãy tải lại trước khi thao tác.');
            }
            $lines = $count->lines()->orderBy('line_no')->lockForUpdate()->get();
            $now = $this->clock->now();
            if ($verb === 'save') {
                $updates = collect($lineUpdates)->keyBy('id');
                $known = $lines->keyBy('id');
                foreach ($updates as $lineId => $values) {
                    if (! $known->has($lineId)) {
                        throw ValidationException::withMessages(['lines' => 'Chỉ được nhập các dòng lô và tình trạng đã chụp khi bắt đầu đếm.']);
                    }
                    $known->get($lineId)->fill(collect($values)->except('id')->all());
                }
                $this->validateLines($lines, false);
                $this->observations->save($count, $lines, $data['physical_lots'] ?? null);
                foreach ($lines as $line) {
                    if ($line->isDirty()) {
                        $line->save();
                    }
                }
                if (array_key_exists('attachment_ids', $data)) {
                    $this->attachments->claim($actor, $count->site_id, InventoryAttachments::STOCK_COUNT_IMAGE, $data['attachment_ids'], 'STOCK_COUNT', $count->id);
                    $count->attachment_ids = $data['attachment_ids'];
                }
            } elseif ($verb === 'cancel') {
                $count->fill(['status' => 'CANCELLED', 'cancelled_by' => $actor->id, 'cancelled_at' => $now, 'cancel_reason' => 'Hủy phiên kiểm kê nháp.']);
                $shift->fill(['status' => 'OPEN', 'version' => $shift->version + 1])->save();
            } elseif ($verb === 'return') {
                $count->fill(['status' => 'DRAFT', 'returned_by' => $actor->id, 'returned_at' => $now, 'return_reason' => $returnReason]);
            } else {
                $this->validateLines($lines, true);
                $this->observations->validate($count, $lines, true);
                if ($verb === 'submit') {
                    $count->fill(['status' => 'SUBMITTED', 'submitted_by' => $actor->id, 'submitted_at' => $now]);
                } else {
                    $count->fill(['status' => 'APPROVED', 'approved_by' => $actor->id, 'approved_at' => $now,
                        'approved_version' => $count->version + 1, 'approved_fingerprint' => $this->book->fingerprint($count, $lines)]);
                }
            }
            $count->version++;
            $count->save();
            match ($verb) {
                'submit' => $this->notifications->submitted($count), 'approve' => $this->notifications->approved($count),
                'return' => $this->notifications->returned($count), default => null,
            };
            $result = $this->result($count, $shift);
            if ($verb === 'cancel') {
                $this->cashLifecycle->cancelled($actor, $shift, $count, $context, ['stock_count_id' => $id, 'data' => $data], $result);
            }
            $this->audit->record($context, 'inventory.stock-count.'.$verb, $before, $result, $count->id);

            return $result;
        }, fn (array $result) => $this->reads->count($actor, StockCount::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function close(User $actor, string $shiftId, string $key, array $input): array
    {
        Validator::make(['shift_id' => $shiftId], ['shift_id' => ['required', 'uuid']])->validate();
        $data = StockCountData::close($input);
        $scope = Shift::query()->findOrFail($shiftId);
        $context = new CommandContext($actor->id, 'shifts.close', $key, $scope->site_id);

        return $this->commands->run($context, ['shift_id' => $shiftId, 'data' => $data], function () use ($actor, $shiftId, $data, $context, $scope): array {
            $this->reads->site($actor, $scope->site_id);
            $this->access->authorize($actor, 'shifts.close', $scope->site_id);
            $shift = $this->lockShift($scope->site_id, $shiftId, 'COUNTING');
            $this->version($shift->version, $data['version'], 'SHIFT_VERSION_CONFLICT');
            $count = StockCount::query()->whereKey($data['stock_count_id'])->where('site_id', $shift->site_id)->where('shift_id', $shift->id)->lockForUpdate()->firstOrFail();
            $this->version($count->version, $data['stock_count_version'], 'STOCK_COUNT_VERSION_CONFLICT');
            if ($count->status !== 'APPROVED' || $count->approved_version !== $count->version) {
                throw new DomainError('STOCK_COUNT_NOT_APPROVED', 'Chỉ chốt ca bằng đúng phiên kiểm kê và phiên bản đã duyệt.');
            }
            $cashClose = $this->cashLifecycle->prepareClose($actor, $shift, $count, $data, $context);
            $lines = $count->lines()->orderBy('line_no')->lockForUpdate()->get();
            $this->validateLines($lines, true, false);
            $this->observations->validate($count, $lines, true);
            if (! hash_equals($count->approved_fingerprint ?? '', $this->book->fingerprint($count, $lines))) {
                throw new DomainError('STOCK_COUNT_APPROVAL_CHANGED', 'Số cân hoặc bằng chứng đã khác nội dung được duyệt.');
            }
            $now = $this->clock->now();
            $count->fill(['status' => 'POSTING', 'posting_by' => $actor->id, 'posting_at' => $now])->save();
            try {
                $snapshot = $this->posting->post($actor, $shift, $count, $lines, $context);
            } catch (OverflowException) {
                throw ValidationException::withMessages(['stock_count_id' => 'Tổng lượng kiểm kê vượt giới hạn lưu.']);
            }
            $count->fill(['status' => 'POSTED', 'posted_by' => $actor->id, 'posted_at' => $now, 'version' => $count->version + 1])->save();
            $shift->fill(['status' => 'CLOSED', 'closed_by' => $actor->id, 'closed_at' => $now, 'version' => $shift->version + 1])->save();
            $this->notifications->closed($snapshot);
            $result = ['document_id' => $snapshot->id, 'status' => 'CLOSED', 'version' => $snapshot->version, 'site_id' => $shift->site_id,
                'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'shift_version' => $shift->version,
                'stock_count_id' => $count->id, 'count_version' => $count->version, 'closed_at' => $now->format('Y-m-d\TH:i:s.u\Z')];
            $result = $this->cashLifecycle->closed($actor, $shift, $count, $snapshot, $cashClose, $context, ['shift_id' => $shiftId, 'data' => $data], $result);
            $this->audit->record($context, 'shifts.closed', ['status' => 'COUNTING', 'version' => $data['version']], $result, $snapshot->id);

            return $result;
        }, fn (array $result) => $this->reads->document($actor, ShiftCloseSnapshot::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    private function lockShift(string $siteId, string $shiftId, string $status): Shift
    {
        $site = Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng vận hành.');
        }

        return $this->cashLifecycle->lockShift($site, $shiftId, $status);
    }

    /** @param Collection<int, StockCountLine> $lines */
    private function validateLines(Collection $lines, bool $complete, bool $activeReasons = true): void
    {
        $reasonIds = $lines->flatMap(fn (StockCountLine $line): array => [$line->waste_reason_id, $line->adjustment_reason_id])->filter()->unique()->sort()->values()->all();
        $reasons = Reason::query()->whereIn('id', $reasonIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($lines as $line) {
            $field = 'lines.'.($line->line_no - 1).'.';
            if ($complete && $line->actual_qty === null) {
                throw ValidationException::withMessages([$field.'actual_qty' => 'Cần nhập số cân; bỏ trống khác với cân được 0 kg.']);
            }
            try {
                $math = $this->math->line($line->book_qty, $line->actual_qty, $line->new_waste_qty);
            } catch (InvalidArgumentException|OverflowException) {
                throw ValidationException::withMessages([$field.'new_waste_qty' => 'Hao hụt mới phải từ 0 đến tồn sổ; lượng dùng tối đa 3 số lẻ.']);
            }
            foreach (['waste_reason_id' => 'WASTE', 'adjustment_reason_id' => 'ADJUSTMENT'] as $key => $type) {
                $needed = $key === 'waste_reason_id' ? $math['new_waste_qty'] !== '0.000'
                    : $math['adjustment_qty'] !== null && $math['adjustment_qty'] !== '0.000';
                $reasonId = $line->getAttribute($key);
                $reason = $reasonId === null ? null : $reasons->get($reasonId);
                if (($needed && $reason === null) || ($reason !== null && (($activeReasons && ! $reason->is_active) || $reason->type !== $type)) || ($reasonId !== null && $reason === null)) {
                    throw ValidationException::withMessages([$field.$key => 'Chọn lý do đang dùng và đúng loại hao hụt hoặc điều chỉnh.']);
                }
            }
            if ($math['adjustment_qty'] !== null && Quantity::of($math['adjustment_qty'])->isPositive()
                && ($line->verification_note === null || trim($line->verification_note) === '')) {
                throw ValidationException::withMessages([$field.'verification_note' => 'Điều chỉnh tăng cần ghi kết quả xác minh nguồn của lô đã biết.']);
            }
        }
    }

    private function version(int $current, int $expected, string $code): void
    {
        if ($current !== $expected) {
            throw new DomainError($code, 'Dữ liệu đã đổi. Hãy kiểm tra phiên bản hiện tại.', 409, ['current_version' => $current]);
        }
    }

    /** @return array<string, mixed> */
    private function result(StockCount $count, Shift $shift): array
    {
        return ['document_id' => $count->id, 'status' => $count->status, 'version' => $count->version,
            'site_id' => $count->site_id, 'shift_id' => $shift->id, 'business_period_id' => $count->business_period_id,
            'shift_version' => $shift->version, 'cutoff_at' => $count->cutoff_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
    }
}

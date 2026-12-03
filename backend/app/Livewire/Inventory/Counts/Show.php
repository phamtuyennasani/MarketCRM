<?php

namespace App\Livewire\Inventory\Counts;

use App\Livewire\Inventory\Concerns\HandlesStockCommand;
use App\Livewire\Inventory\Concerns\UploadsStockImages;
use App\Models\Shift;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\ReturnStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Modules\Inventory\Queries\StockOperationCatalog;
use App\Modules\Shifts\Actions\CloseShift;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use HandlesStockCommand, UploadsStockImages;

    #[Locked]
    public string $countId;

    #[Locked]
    public string $siteId;

    #[Locked]
    public string $shiftId;

    #[Locked]
    public int $expectedVersion;

    #[Locked]
    public int $expectedShiftVersion;

    #[Locked]
    public string $operation = '';

    #[Locked]
    public bool $dirty = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $returnReason = '';

    public function mount(string $count): void
    {
        $this->countId = $count;
        $this->loadDraft();
    }

    public function updated(string $property): void
    {
        $this->guardStockEditing();
        abort_if($this->imagePending, 409, 'Cần xác định kết quả tải ảnh trước.');
        if (str_starts_with($property, 'form.')) {
            $this->dirty = true;
        }
    }

    public function save(): void
    {
        abort_if($this->imagePending, 409, 'Cần xác định kết quả tải ảnh trước.');
        if (! $this->pending) {
            $this->operation = 'save';
            $this->commandOperation = 'inventory.stock-count.save';
        }
        abort_unless($this->operation === 'save', 409, 'Cần xác định thao tác đang gửi trước.');
        $this->runStockCommand('inventory.stock-count.save', $this->stockCommandInput(), fn (array $input): array => app(SaveStockCount::class)->handle(auth()->user(), $this->countId, $this->requestKey, $input));
    }

    public function prepare(string $operation): void
    {
        $this->guardStockEditing();
        abort_if($this->imagePending, 409, 'Cần xác định kết quả tải ảnh trước.');
        abort_if($this->dirty, 422, 'Lưu số cân đang nhập trước khi chuyển bước.');
        abort_unless(in_array($operation, ['submit', 'approve', 'return', 'cancel', 'close'], true), 404);
        $entry = app(StockCountQuery::class)->show(auth()->user(), $this->countId);
        abort_unless($entry['permissions'][$operation], 403);
        if ($entry['version'] !== $this->expectedVersion) {
            $this->failure = 'Phiên kiểm kê đã thay đổi. Đọc lại để kiểm tra số cân mới trước khi tiếp tục.';

            return;
        }
        $this->operation = $operation;
        $this->commandOperation = $operation === 'close' ? 'shifts.close' : 'inventory.stock-count.'.$operation;
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftVersion = $entry['shift_version'];
        $this->requestKey = (string) Str::uuid();
        $this->lastInput = [];
        $this->returnReason = '';
        $this->failure = '';
    }

    public function confirm(): void
    {
        abort_unless(in_array($this->operation, ['submit', 'approve', 'return', 'cancel', 'close'], true), 422);
        abort_if(! $this->pending && $this->dirty, 422, 'Lưu số cân đang nhập trước khi chuyển bước.');
        $this->runStockCommand($this->commandOperation, $this->stockCommandInput(), function (array $input): array {
            $action = match ($this->operation) {
                'submit' => SubmitStockCount::class, 'approve' => ApproveStockCount::class, 'return' => ReturnStockCount::class,
                'cancel' => CancelStockCount::class, default => CloseShift::class,
            };

            return app($action)->handle(auth()->user(), $this->operation === 'close' ? $this->shiftId : $this->countId, $this->requestKey, $input);
        });
    }

    public function retry(): void
    {
        if ($this->operation === 'save') {
            $this->save();
        } else {
            $this->confirm();
        }
    }

    public function reloadForReview(): void
    {
        $this->guardStockEditing();
        $this->loadDraft();
        $this->notice = 'Đã đọc lại phiên bản hiện tại. Kiểm tra số cân và lý do trước khi tiếp tục.';
    }

    public function cancelOperation(): void
    {
        $this->guardStockEditing();
        $this->operation = 'save';
        $this->commandOperation = 'inventory.stock-count.save';
        $this->lastInput = [];
    }

    private function loadDraft(): void
    {
        $entry = app(StockCountQuery::class)->show(auth()->user(), $this->countId);
        $this->siteId = $entry['site_id'];
        $this->shiftId = $entry['shift_id'];
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftVersion = $entry['shift_version'];
        $this->form = ['lines' => [], 'attachment_ids' => $entry['attachment_ids'], 'physical_lots' => []];
        foreach ($entry['physical_lots'] as $physical) {
            $this->form['physical_lots'][] = ['lot_id' => $physical['lot_id'], 'physical_qty' => $physical['physical_qty'] ?? '',
                'separation_confirmed' => $physical['separation_confirmed']];
        }
        foreach ($entry['lines'] as $line) {
            $row = array_intersect_key($line, array_flip(['id', 'actual_qty', 'new_waste_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes']));
            foreach (['actual_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes'] as $field) {
                $row[$field] ??= '';
            }
            $this->form['lines'][] = $row;
        }
        $this->requestKey = (string) Str::uuid();
        $this->imageKey = (string) Str::uuid();
        $this->operation = 'save';
        $this->commandOperation = 'inventory.stock-count.save';
        $this->lastInput = [];
        $this->dirty = false;
        $this->resetValidation();
        $this->failure = '';
    }

    /** @return array<string, mixed> */
    protected function stockCommandInput(): array
    {
        if ($this->pending) {
            return $this->lastInput;
        }
        if ($this->operation === 'close') {
            return ['stock_count_id' => $this->countId, 'stock_count_version' => $this->expectedVersion, 'version' => $this->expectedShiftVersion];
        }
        if ($this->operation !== 'save') {
            return ['version' => $this->expectedVersion, ...($this->operation === 'return' ? ['reason' => $this->returnReason] : [])];
        }
        $lines = [];
        foreach ($this->form['lines'] as $line) {
            $row = array_intersect_key($line, array_flip(['id', 'actual_qty', 'new_waste_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes']));
            foreach (['actual_qty', 'waste_reason_id', 'adjustment_reason_id', 'verification_note', 'notes'] as $field) {
                if (($row[$field] ?? '') === '') {
                    $row[$field] = null;
                }
            }
            $lines[] = $row;
        }

        $physical = [];
        foreach ($this->form['physical_lots'] as $row) {
            $physical[] = ['lot_id' => $row['lot_id'], 'physical_qty' => $row['physical_qty'] === '' ? null : $row['physical_qty'],
                'separation_confirmed' => $row['separation_confirmed']];
        }

        return ['version' => $this->expectedVersion, 'lines' => $lines, 'attachment_ids' => $this->form['attachment_ids'], 'physical_lots' => $physical];
    }

    /** @param array<string, mixed> $result */
    protected function acceptStockResult(array $result): void
    {
        if ($this->operation === 'close') {
            $this->redirectRoute('crm.shifts.close-report', ['shift' => $this->shiftId], navigate: true);

            return;
        }
        $operation = $this->operation;
        $this->loadDraft();
        $this->resolveStockCommand();
        $this->notice = match ($operation) {
            'save' => 'Đã lưu số cân; sổ kho chưa thay đổi.', 'submit' => 'Đã gửi kiểm kê để duyệt.',
            'approve' => 'Đã duyệt. Sổ kho chỉ thay đổi khi chốt ca.', 'return' => 'Đã trả lại bản nháp để sửa số cân.',
            default => 'Đã hủy kiểm kê. Ca trở lại đang mở; sổ kho không thay đổi.',
        };
    }

    public function render(): View
    {
        $entry = app(StockCountQuery::class)->show(auth()->user(), $this->countId);

        return view('livewire.inventory.counts.show', ['entry' => $entry,
            'cashCloseRequired' => config('crm.schema_profile') === 'full' && Shift::query()->whereKey($this->shiftId)->where('operating_mode', 'STOCK_AND_CASH')->exists(),
            'reasons' => app(StockOperationCatalog::class)->reasons(auth()->user(), $this->siteId)])->layout('layouts::app');
    }

    protected function imagePurpose(): string
    {
        return InventoryAttachments::STOCK_COUNT_IMAGE;
    }

    protected function imageAdded(): void
    {
        $this->dirty = true;
    }

    protected function guardImageEditing(): void
    {
        $this->guardStockEditing();
        abort_unless($this->operation === 'save', 409, 'Hoàn tất hoặc hủy bước xác nhận trước khi đổi ảnh.');
    }
}

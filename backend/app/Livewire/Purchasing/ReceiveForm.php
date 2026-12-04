<?php

namespace App\Livewire\Purchasing;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Livewire\Shifts\HandlesCommandFailure;
use App\Models\Shift;
use App\Modules\Identity\Access;
use App\Modules\Purchasing\Actions\ReceiveGoods;
use App\Modules\Purchasing\Actions\StoreReceiptImage;
use App\Modules\Purchasing\Data\ReceiveGoodsData;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Commands\RequestResultLookup;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

class ReceiveForm extends Component
{
    use HandlesCommandFailure, WithFileUploads;
    use RequiresFieldApp;

    #[Locked]
    public string $planId;

    #[Locked]
    public string $siteId;

    #[Locked]
    public int $expectedVersion;

    #[Locked]
    public ?string $expectedShiftId = null;

    #[Locked]
    public string $requestKey;

    /** @var list<array{id: string, url: string}> */
    #[Locked]
    public array $images = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $confirmedInput = [];

    /** @var array<string, mixed> */
    public array $form = [];

    public ?UploadedFile $photo = null;

    public bool $confirmationOpen = false;

    #[Locked]
    public bool $pending = false;

    public function mount(string $plan): void
    {
        $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $plan);
        abort_unless($entry['permissions']['receive'], 403, 'Phiếu chưa đủ điều kiện hoặc bạn không có quyền nhận tại điểm này.');
        $this->planId = $entry['id'];
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftId = Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')->value('id');
        $this->requestKey = (string) Str::uuid();
        $this->form = ['notes' => '', 'lines' => []];
        foreach ($entry['lines'] as $line) {
            $this->form['lines'][] = ['purchase_plan_line_id' => $line['id'], 'selected' => false, 'accepted_qty' => '', 'condition' => 'SELLABLE', 'discrepancy_note' => '', 'unit_cost' => null];
        }
    }

    public function updated(string $property): void
    {
        abort_if($this->pending, 409, 'Đang chờ kết quả, giữ nguyên nội dung yêu cầu.');
        if (str_starts_with($property, 'form.')) {
            $this->confirmationOpen = false;
            $this->confirmedInput = [];
        }
    }

    public function fillRemaining(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi thay đổi nội dung.');
        $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $this->planId);
        $remaining = [];
        foreach ($entry['lines'] as $source) {
            $remaining[$source['id']] = $source;
        }
        foreach ($this->form['lines'] as &$line) {
            $source = $remaining[$line['purchase_plan_line_id']] ?? null;
            if ($source && Quantity::of($source['remaining_qty'])->isPositive()) {
                $line['accepted_qty'] = $source['remaining_qty'];
                $line['selected'] = true;
            }
        }
        unset($line);
        $this->confirmationOpen = false;
        $this->confirmedInput = [];
    }

    public function uploadPhoto(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi thay đổi nội dung.');
        $this->submitCommand(function (): void {
            abort_if(count($this->images) >= 10, 422, 'Mỗi phiếu nhận tối đa 10 ảnh.');
            $this->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=6000,max_height=6000']]);
            if ($this->photo === null) {
                return;
            }
            $fingerprint = hash_file('sha256', $this->photo->getRealPath());
            if ($fingerprint === false) {
                throw new \RuntimeException('Cannot read upload fingerprint.');
            }
            $result = app(StoreReceiptImage::class)->handle(auth()->user(), $this->photo, $this->requestKey.'-img-'.substr($fingerprint, 0, 16), $this->siteId);
            if (! collect($this->images)->contains('id', $result['attachment_id'])) {
                $this->images[] = ['id' => $result['attachment_id'], 'url' => route('crm.receipt-images.show', $result['attachment_id'])];
            }
            $this->photo = null;
            $this->confirmationOpen = false;
            $this->confirmedInput = [];
            $this->notice = 'Đã tải ảnh riêng tư cho phiếu nhận này.';
        });
    }

    public function removePhoto(int $index): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi thay đổi nội dung.');
        $images = $this->images;
        unset($images[$index]);
        $this->images = array_values($images);
        $this->confirmationOpen = false;
        $this->confirmedInput = [];
    }

    public function prepare(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi thay đổi nội dung.');
        $this->submitCommand(function (): void {
            if ($this->expectedShiftId === null) {
                throw ValidationException::withMessages(['shift' => 'Cần mở ca tại điểm rồi đọc lại phiếu trước khi xác nhận nhận hàng.']);
            }
            $input = ['site_id' => $this->siteId, 'expected_shift_id' => $this->expectedShiftId, 'version' => $this->expectedVersion,
                'notes' => $this->form['notes'] ?? '', 'attachment_ids' => array_column($this->images, 'id'), 'lines' => []];
            foreach ($this->form['lines'] ?? [] as $line) {
                if ($line['selected'] ?? false) {
                    $input['lines'][] = array_intersect_key($line, array_flip(['purchase_plan_line_id', 'accepted_qty', 'condition', 'discrepancy_note', 'unit_cost']));
                }
            }
            // Validate exact kg and allowed fields before presenting the final review.
            ReceiveGoodsData::from($input);
            $this->confirmedInput = $input;
            $this->confirmationOpen = true;
        });
    }

    public function receive(): void
    {
        abort_unless($this->confirmationOpen && $this->confirmedInput !== [], 422, 'Cần kiểm tra số cân trước khi xác nhận.');
        $this->pending = true;
        $this->resetValidation();
        $this->failure = '';
        try {
            $result = app(ReceiveGoods::class)->handle(auth()->user(), $this->planId, $this->requestKey, $this->confirmedInput);
            $this->redirectRoute('crm.goods-receipts.show', ['receipt' => $result['document_id']], navigate: true);
        } catch (ValidationException $exception) {
            $this->pending = false;
            $this->dispatch('crm-command-resolved', source: $this->getId());
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->pending = $exception instanceof RequestInProgress || $exception->errorCode === 'REQUEST_KEY_CONFLICT';
            if (! $this->pending) {
                $this->dispatch('crm-command-resolved', source: $this->getId());
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả. Giữ nguyên số cân và tra lại yêu cầu hoặc thử lại cùng nội dung.';
        }
    }

    public function lookupResult(): void
    {
        $this->pending = true;
        $this->failure = '';
        try {
            $result = app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => 'purchasing.goods-receipt.receive', 'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->redirectRoute('crm.goods-receipts.show', ['receipt' => $result['document_id']], navigate: true);
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả đã ghi nhận. Tiếp tục giữ nguyên yêu cầu và thử lại cùng nội dung.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Dữ liệu và mã yêu cầu vẫn được giữ.';
        }
    }

    public function reloadForReview(): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả yêu cầu cũ trước khi đọc lại.');
        $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $this->planId);
        abort_unless($entry['permissions']['receive'], 409, 'Phiếu hiện không còn cho phép thực nhận.');
        $this->expectedVersion = $entry['version'];
        $this->expectedShiftId = Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')->value('id');
        $this->requestKey = (string) Str::uuid();
        $this->confirmedInput = [];
        $this->confirmationOpen = false;
        $this->resetValidation();
        $this->failure = '';
        $this->notice = 'Đã đọc lại số còn chờ và ca hiện tại. Số cân nhập vẫn được giữ; kiểm tra lại rồi xác nhận bằng yêu cầu mới.';
    }

    public function cancelReview(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi thay đổi nội dung.');
        $this->confirmationOpen = false;
    }

    public function render(): View
    {
        $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $this->planId);
        $access = app(Access::class);
        if (! $this->pending) {
            $access->authorize(auth()->user(), 'goods-receipts.create', $this->siteId);
        }
        $shift = Shift::query()->with('period')->where('site_id', $this->siteId)->whereIn('status', ['OPEN', 'COUNTING'])->first();
        $lines = [];
        foreach ($entry['lines'] as $source) {
            $lines[$source['id']] = $source;
        }
        $total = Quantity::of('0');
        foreach ($this->confirmedInput['lines'] ?? [] as $line) {
            $total = $total->plus(Quantity::of($line['accepted_qty']));
        }

        return view('livewire.purchasing.receive-form', ['entry' => $entry, 'planLines' => $lines, 'currentShift' => $shift, 'totalQty' => $total->toString(),
            'canManageCosts' => $access->allows(auth()->user(), 'costs.view', $this->siteId) && $access->allows(auth()->user(), 'costs.manage', $this->siteId)])->layout('layouts::app');
    }
}

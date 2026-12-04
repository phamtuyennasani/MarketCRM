<?php

namespace App\Livewire\Inventory\Documents;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Livewire\Inventory\Concerns\HandlesStockCommand;
use App\Livewire\Inventory\Concerns\UploadsStockImages;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Queries\StockOperationCatalog;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Http\FormSiteSelection;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class Form extends Component
{
    use HandlesStockCommand { resolveStockCommand as private resolveStockState; }
    use RequiresFieldApp;
    use UploadsStockImages;

    protected string $kind = 'waste';

    #[Locked]
    public string $siteId = '';

    #[Locked]
    public ?string $expectedShiftId = null;

    #[Locked]
    public bool $reviewing = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $sites = $this->creationSites();
        abort_if($sites->isEmpty(), 403);
        $this->siteId = FormSiteSelection::resolve($sites);
        $access = app(Access::class);
        if ($this->siteId !== '') {
            app(StockCountAccess::class)->site(auth()->user(), $this->siteId);
            $this->expectedShiftId = Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')->value('id');
        }
        $this->requestKey = (string) Str::uuid();
        $this->imageKey = (string) Str::uuid();
        $this->commandOperation = $this->kind === 'waste' ? 'inventory.waste.post' : 'inventory.condition-change.post';
        $source = $this->siteId !== '' && $access->allows(auth()->user(), 'hold.create', $this->siteId) ? 'SELLABLE' : 'HOLD';
        $this->form = ['code' => ($this->kind === 'waste' ? 'HH-' : 'TT-').strtoupper(substr((string) Str::uuid(), -12)),
            'notes' => '', 'reason' => '', 'from_condition' => $source, 'attachment_ids' => [], 'lines' => []];
        $this->addLine();
    }

    public function updated(string $property): void
    {
        $this->guardFormEditing();
    }

    private function guardFormEditing(): void
    {
        $this->guardStockEditing();
        abort_if($this->imagePending || $this->reviewing, 409, 'Cần hoàn tất bước đang thực hiện trước khi sửa nội dung.');
    }

    public function addLine(): void
    {
        $this->guardFormEditing();
        $this->form['lines'][] = ['lot_id' => '', 'qty' => '', 'condition' => 'SELLABLE', 'reason_id' => '', 'notes' => ''];
    }

    public function removeLine(int $index): void
    {
        $this->guardFormEditing();
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
    }

    public function refreshShift(): void
    {
        $this->guardFormEditing();
        $this->expectedShiftId = Shift::query()->where('site_id', $this->siteId)->where('status', 'OPEN')->value('id');
        $this->notice = 'Đã đọc lại ca. Nội dung đang nhập được giữ nguyên.';
    }

    public function prepareReview(): void
    {
        $this->guardFormEditing();
        abort_unless($this->siteId !== '', 422, 'Chọn sạp trước khi xem lại nội dung.');
        $this->lastInput = $this->stockCommandInput();
        $this->reviewing = true;
        $this->failure = '';
    }

    public function editReview(): void
    {
        $this->guardStockEditing();
        $this->reviewing = false;
        $this->lastInput = [];
    }

    public function save(): void
    {
        abort_unless($this->reviewing, 422, 'Cần xem lại nội dung trước khi ghi sổ.');
        abort_if($this->imagePending, 409, 'Cần xác định kết quả tải ảnh trước.');
        $this->runStockCommand($this->commandOperation, $this->lastInput, function (array $input): array {
            return $this->kind === 'waste' ? app(PostWaste::class)->handle(auth()->user(), $this->requestKey, $input)
                : app(ChangeStockCondition::class)->handle(auth()->user(), $this->requestKey, $input);
        });
    }

    /** @return array<string, mixed> */
    protected function stockCommandInput(): array
    {
        $input = ['site_id' => $this->siteId, 'expected_shift_id' => $this->expectedShiftId, 'code' => $this->form['code'],
            'notes' => $this->form['notes'], 'attachment_ids' => $this->form['attachment_ids'], 'lines' => []];
        foreach ($this->form['lines'] as $line) {
            $input['lines'][] = array_intersect_key($line, array_flip($this->kind === 'waste' ? ['lot_id', 'qty', 'condition', 'reason_id', 'notes'] : ['lot_id', 'qty', 'notes']));
        }
        if ($this->kind === 'condition') {
            $input += ['from_condition' => $this->form['from_condition'], 'to_condition' => $this->form['from_condition'] === 'SELLABLE' ? 'HOLD' : 'SELLABLE', 'reason' => $this->form['reason']];
        }

        return $input;
    }

    /** @param array<string, mixed> $result */
    protected function acceptStockResult(array $result): void
    {
        $this->redirectRoute($this->kind === 'waste' ? 'crm.waste.show' : 'crm.condition-changes.show', ['document' => $result['document_id']], navigate: true);
    }

    protected function resolveStockCommand(): void
    {
        $this->resolveStockState();
        $this->reviewing = false;
    }

    protected function imagePurpose(): string
    {
        return $this->kind === 'waste' ? InventoryAttachments::WASTE_IMAGE : InventoryAttachments::STOCK_CONDITION_IMAGE;
    }

    protected function imageAdded(): void {}

    protected function guardImageEditing(): void
    {
        $this->guardStockEditing();
        abort_unless($this->siteId !== '', 422, 'Chọn sạp trước khi tải ảnh.');
        abort_if($this->reviewing, 409, 'Quay lại sửa nội dung trước khi đổi ảnh.');
    }

    /** @return Collection<int, Site> */
    private function creationSites(): Collection
    {
        $access = app(Access::class);

        return FormSiteSelection::sites(auth()->user(), ['stock.view', 'shifts.view'])
            ->filter(fn (Site $site): bool => $this->kind === 'waste'
                ? $access->allows(auth()->user(), 'wastage.create', $site->id)
                : ($access->allows(auth()->user(), 'hold.create', $site->id) || $access->allows(auth()->user(), 'hold.release', $site->id)));
    }

    public function render(): View
    {
        $creationSites = $this->creationSites();
        $site = null;
        $balances = [];
        $reasons = [];
        $currentShift = null;
        $canPost = false;
        if ($this->siteId !== '') {
            app(StockCountAccess::class)->site(auth()->user(), $this->siteId);
            $site = Site::query()->findOrFail($this->siteId);
            $access = app(Access::class);
            $catalog = app(StockOperationCatalog::class);
            $balances = $catalog->balances(auth()->user(), $this->siteId);
            $reasons = $catalog->reasons(auth()->user(), $this->siteId);
            $currentShift = Shift::query()->with('period')->where('site_id', $this->siteId)->whereIn('status', ['OPEN', 'COUNTING'])->first();
            $canPost = $this->kind === 'waste' ? $access->allows(auth()->user(), 'wastage.create', $this->siteId)
                : $access->allows(auth()->user(), $this->form['from_condition'] === 'SELLABLE' ? 'hold.create' : 'hold.release', $this->siteId);
        } else {
            abort_if($creationSites->isEmpty(), 403);
        }

        return view('livewire.inventory.documents.form', compact('site', 'balances', 'reasons', 'currentShift', 'canPost', 'creationSites') + [
            'kind' => $this->kind, 'imageSegment' => InventoryAttachments::type($this->imagePurpose())['segment'],
        ])->layout('layouts::app');
    }
}

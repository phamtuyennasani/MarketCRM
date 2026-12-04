<?php

namespace App\Livewire\Catalog;

use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogData;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Catalog\StoreProductImage;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Http\FormSiteSelection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

abstract class CatalogForm extends CatalogComponent
{
    use WithFileUploads;

    #[Locked]
    public ?string $id = null;

    #[Locked]
    public string $requestKey;

    /** @var array<string, mixed> */
    public array $data = [];

    public ?UploadedFile $photo = null;

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $duplicates = [];

    #[Locked]
    public bool $duplicateWarning = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $conflict = [];

    #[Locked]
    public bool $pending = false;

    public function mount(?string $id = null): void
    {
        $this->id = $id;
        $this->requestKey = (string) Str::uuid();
        if ($this->requiresSiteSelection()) {
            $sites = FormSiteSelection::sites($this->actor(), ['customers.create']);
            abort_if($sites->isEmpty(), 403);
            $this->commandSiteId = FormSiteSelection::resolve($sites) ?: null;
        }
        if (! $this->requiresSiteSelection()) {
            $this->loadEntry();
        }
    }

    private function requiresSiteSelection(): bool
    {
        return $this->id === null && $this->kind() === CatalogKind::Customers
            && ! app(CatalogAccess::class)->canManage($this->actor(), $this->kind()) && $this->siteId() === null;
    }

    public function save(SaveCatalogEntry $save, StoreProductImage $images): void
    {
        abort_if($this->requiresSiteSelection(), 422, 'Chọn sạp trước khi tạo khách hàng.');
        $this->resetErrorBag();
        $kind = $this->kind();
        $siteId = $this->siteId();
        try {
            $input = $this->data;
            CatalogData::from($kind, $input, $this->id === null);
            if ($kind === CatalogKind::Products && $this->photo !== null) {
                $this->validate(['photo' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=6000,max_height=6000']]);
                $imageKey = $this->requestKey.'-img-'.substr(StoreProductImage::fingerprint($this->photo), 0, 16);
                $image = $images->handle($this->actor(), $this->photo, $imageKey);
                $input['image_attachment_id'] = $image['attachment_id'];
                $this->data['image_attachment_id'] = $image['attachment_id'];
            }
            $result = $save->handle($this->actor(), $kind, $input, $this->requestKey, $this->id, $siteId);
            $this->pending = false;
            session()->flash('catalog_message', 'Đã lưu '.$kind->label().'.');
            try {
                app(CatalogAccess::class)->authorizeView($this->actor(), $kind, $siteId);
                $this->redirectRoute('crm.'.$kind->value.'.show', ['id' => $result['document_id']], navigate: true);
            } catch (AuthorizationException) {
                $this->id = null;
                $this->requestKey = (string) Str::uuid();
                $this->photo = null;
                $this->loadEntry();
            }
        } catch (DomainError $exception) {
            $this->pending = $exception instanceof RequestInProgress;
            $this->duplicates = $exception->details['duplicates'] ?? [];
            $this->duplicateWarning = $exception->errorCode === 'CUSTOMER_PHONE_DUPLICATE';
            $this->conflict = $exception->details['current'] ?? [];
            $this->addError('form', $exception->getMessage());
        }
    }

    public function confirmDuplicateAndSave(SaveCatalogEntry $save, StoreProductImage $images): void
    {
        $this->data['confirm_duplicate_phone'] = true;
        $this->save($save, $images);
    }

    public function reloadEntry(): void
    {
        abort_if($this->pending, 409);
        $this->loadEntry();
        $this->requestKey = (string) Str::uuid();
        $this->photo = null;
        $this->conflict = [];
        $this->duplicates = [];
        $this->duplicateWarning = false;
        $this->resetErrorBag();
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'data.') && $property !== 'data.confirm_duplicate_phone') {
            unset($this->data['confirm_duplicate_phone']);
            $this->duplicateWarning = false;
            $this->duplicates = [];
        }
    }

    protected function loadEntry(): void
    {
        $kind = $this->kind();
        app(CatalogAccess::class)->authorizeWrite($this->actor(), $kind, $this->id === null, $this->siteId());
        $record = $this->id === null ? null : $kind->model()::query()->findOrFail($this->id);
        $this->data = [];
        foreach ($kind->fields() as $field) {
            $this->data[$field] = $record?->getAttribute($field) ?? match ($field) {
                'is_active' => true, 'unit' => 'kg', 'type' => $kind === CatalogKind::Reasons ? 'WASTE' : 'WHOLESALE',
                'code', 'name' => '', default => null,
            };
        }
        if ($record !== null) {
            $this->data['version'] = $record->version;
        }
    }

    public function render(): View
    {
        $waitingForSite = $this->requiresSiteSelection();
        $creationSites = FormSiteSelection::sites($this->actor(), ['customers.create']);
        if ($waitingForSite) {
            abort_if($creationSites->isEmpty(), 403);
        } else {
            app(CatalogAccess::class)->authorizeWrite($this->actor(), $this->kind(), $this->id === null, $this->siteId());
        }

        return view('livewire.catalog.form', ['kind' => $this->kind(), 'waitingForSite' => $waitingForSite, 'creationSites' => $creationSites])
            ->layout('layouts::app', ['title' => $this->kind()->label()]);
    }
}

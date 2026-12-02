<?php

namespace App\Livewire\Inventory\Concerns;

use App\Modules\Inventory\Attachments\StoreInventoryImage;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

trait UploadsStockImages
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $image = null;

    #[Locked]
    public string $imageKey = '';

    #[Locked]
    public bool $imagePending = false;

    public string $imageFailure = '';

    public function uploadImage(): void
    {
        $this->guardImageEditing();
        $this->imagePending = true;
        $this->imageFailure = '';
        try {
            $file = $this->image;
            if ($file === null) {
                throw ValidationException::withMessages(['image' => 'Chọn ảnh trước khi tải.']);
            }
            $result = app(StoreInventoryImage::class)->handle(auth()->user(), $file, $this->imageKey, $this->siteId, $this->imagePurpose());
            $this->form['attachment_ids'] = array_values(array_unique([...($this->form['attachment_ids'] ?? []), $result['attachment_id']]));
            $this->image = null;
            $this->imagePending = false;
            $this->imageKey = (string) Str::uuid();
            $this->dispatch('crm-image-resolved', source: $this->getId());
            $this->imageAdded();
        } catch (ValidationException $exception) {
            $this->imagePending = false;
            $this->imageKey = (string) Str::uuid();
            $this->dispatch('crm-image-resolved', source: $this->getId());
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
        } catch (DomainError $exception) {
            if (! ($exception instanceof RequestInProgress) && $exception->errorCode !== 'REQUEST_KEY_CONFLICT') {
                $this->imagePending = false;
                $this->imageKey = (string) Str::uuid();
                $this->dispatch('crm-image-resolved', source: $this->getId());
            }
            $this->imageFailure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->imageFailure = 'Chưa xác định được kết quả tải ảnh. Giữ ảnh và thử lại cùng yêu cầu.';
        }
    }

    public function removeImage(string $id): void
    {
        $this->guardImageEditing();
        abort_if($this->imagePending, 409, 'Cần xác định kết quả tải ảnh trước.');
        $this->form['attachment_ids'] = array_values(array_filter($this->form['attachment_ids'] ?? [], fn ($value) => $value !== $id));
        $this->imageAdded();
    }

    abstract protected function imagePurpose(): string;

    abstract protected function imageAdded(): void;

    abstract protected function guardImageEditing(): void;
}

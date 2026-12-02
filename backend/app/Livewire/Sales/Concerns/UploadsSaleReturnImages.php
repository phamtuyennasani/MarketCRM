<?php

namespace App\Livewire\Sales\Concerns;

use App\Modules\Sales\Attachments\StoreSaleReturnImage;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

trait UploadsSaleReturnImages
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $image = null;

    #[Locked]
    public string $imageKey = '';

    public string $imageFailure = '';

    public function uploadImage(): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả nhận trả trước khi đổi ảnh.');
        $this->imagePending = true;
        $this->imageFailure = '';
        try {
            $file = $this->image;
            if ($file === null) {
                throw ValidationException::withMessages(['image' => 'Chọn ảnh trước khi tải.']);
            }
            $result = app(StoreSaleReturnImage::class)->handle(auth()->user(), $file, $this->imageKey, $this->siteId);
            $this->form['attachment_ids'] = array_values(array_unique([...$this->form['attachment_ids'], $result['attachment_id']]));
            $this->image = null;
            $this->resolveImage();
            $this->clearPreview();
        } catch (ValidationException $exception) {
            $this->resolveImage();
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
        } catch (DomainError $exception) {
            if (! ($exception instanceof RequestInProgress) && $exception->errorCode !== 'REQUEST_KEY_CONFLICT') {
                $this->resolveImage();
            }
            $this->imageFailure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->imageFailure = 'Chưa rõ kết quả tải ảnh. Giữ ảnh và thử lại cùng yêu cầu.';
        }
    }

    public function removeImage(string $id): void
    {
        $this->guardEditing();
        $this->form['attachment_ids'] = array_values(array_filter($this->form['attachment_ids'], fn ($value) => $value !== $id));
        $this->clearPreview();
    }

    private function resolveImage(): void
    {
        $this->imagePending = false;
        $this->imageKey = (string) Str::uuid();
        $this->dispatch('crm-image-resolved', source: $this->getId());
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Sales\Attachments;

use App\Models\Attachment;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class StoreSaleReturnImage
{
    public const string OPERATION = SaleReturnAttachments::OPERATION;

    public function __construct(private CommandRunner $commands, private SaleReturnAttachments $policy, private AuditWriter $audit) {}

    /** @return array<string, mixed> */
    public function handle(User $actor, UploadedFile $file, string $requestKey, string $siteId): array
    {
        Validator::make(['image' => $file, 'site_id' => $siteId, 'request_key' => $requestKey], [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=6000,max_height=6000'],
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
        ])->validate();
        $id = (string) Str::uuid();
        $path = SaleReturnAttachments::DIRECTORY.'/'.$id.'.'.$file->extension();
        $fingerprint = hash_file('sha256', $file->getRealPath());
        if ($fingerprint === false) {
            throw new RuntimeException('Could not read sale return image contents.');
        }
        $context = new CommandContext($actor->id, SaleReturnAttachments::OPERATION, $requestKey, $siteId);
        try {
            return $this->commands->run($context, ['sha256' => $fingerprint, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()],
                function () use ($actor, $file, $siteId, $id, $path, $context): array {
                    Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
                    if (! $this->policy->create($actor, $siteId)) {
                        throw new AuthorizationException('Bạn không có quyền tải ảnh trả hàng tại điểm này.');
                    }
                    if (Storage::disk('local')->putFileAs(SaleReturnAttachments::DIRECTORY, $file, basename($path)) === false) {
                        throw new RuntimeException('Could not persist private sale return image.');
                    }
                    $attachment = Attachment::query()->create(['id' => $id, 'owner_user_id' => $actor->id, 'site_id' => $siteId,
                        'purpose' => SaleReturnAttachments::PURPOSE, 'disk' => 'local', 'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()]);
                    $this->audit->record($context, 'sales.return-image.stored', after: ['attachment_id' => $id,
                        'mime_type' => $attachment->mime_type, 'size' => $attachment->size], documentId: $id);

                    return ['document_id' => $id, 'attachment_id' => $id, 'mime_type' => $attachment->mime_type,
                        'size' => $attachment->size, 'url' => route('sales.sale-return-images.show', $attachment)];
                }, function (array $result) use ($actor): void {
                    $attachment = Attachment::query()->whereKey($result['attachment_id'])->firstOrFail();
                    if (! $this->policy->view($actor, $attachment)) {
                        throw new AuthorizationException('Bạn không còn quyền xem ảnh trả hàng này.');
                    }
                });
        } catch (Throwable $exception) {
            // Keep an ambiguous committed upload; delete only a newly proved orphan.
            try {
                if (! Attachment::query()->whereKey($id)->exists()) {
                    Storage::disk('local')->delete($path);
                }
            } catch (Throwable) {
                // Storage reconciliation owns an upload with an unknown DB outcome.
            }
            throw $exception;
        }
    }
}

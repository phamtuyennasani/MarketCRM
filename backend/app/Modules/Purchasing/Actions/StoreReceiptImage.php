<?php

namespace App\Modules\Purchasing\Actions;

use App\Models\Attachment;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Purchasing\ReceiptAttachmentPolicy;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class StoreReceiptImage
{
    public const string OPERATION = 'purchasing.receipt-image.store';

    public function __construct(private CommandRunner $commands, private ReceiptAttachmentPolicy $policy, private AuditWriter $audit) {}

    /** @return array<string, mixed> */
    public function handle(User $actor, UploadedFile $file, string $requestKey, string $siteId): array
    {
        Validator::make(['image' => $file, 'site_id' => $siteId, 'request_key' => $requestKey], [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=6000,max_height=6000'],
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
        ])->validate();
        $id = (string) Str::uuid();
        $directory = 'purchasing/receipt-images';
        $path = $directory.'/'.$id.'.'.$file->extension();
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $siteId);
        $fingerprint = hash_file('sha256', $file->getRealPath());
        if ($fingerprint === false) {
            throw new RuntimeException('Could not read receipt image contents.');
        }
        $payload = ['sha256' => $fingerprint, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()];
        try {
            return $this->commands->run($context, $payload, function () use ($actor, $file, $siteId, $id, $directory, $path, $context): array {
                Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
                if (! $this->policy->create($actor, $siteId)) {
                    throw new AuthorizationException('Bạn không có quyền tải ảnh thực nhận tại điểm này.');
                }
                if (Storage::disk('local')->putFileAs($directory, $file, basename($path)) === false) {
                    throw new RuntimeException('Could not persist private receipt image.');
                }
                $attachment = Attachment::query()->create(['id' => $id, 'owner_user_id' => $actor->id, 'site_id' => $siteId,
                    'purpose' => 'GOODS_RECEIPT_IMAGE', 'disk' => 'local', 'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()]);
                $result = ['document_id' => $attachment->id, 'attachment_id' => $attachment->id, 'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size, 'url' => route('purchasing.receipt-images.show', $attachment)];
                $this->audit->record($context, 'purchasing.receipt-image.stored', after: ['attachment_id' => $attachment->id,
                    'mime_type' => $attachment->mime_type, 'size' => $attachment->size], documentId: $attachment->id);

                return $result;
            }, function (array $result) use ($actor): void {
                $attachment = Attachment::query()->whereKey($result['attachment_id'])->firstOrFail();
                if (! $this->policy->view($actor, $attachment)) {
                    throw new AuthorizationException('Bạn không còn quyền xem ảnh thực nhận này.');
                }
            });
        } catch (Throwable $exception) {
            // Never remove a possibly committed file after an ambiguous commit.
            try {
                if (! Attachment::query()->whereKey($id)->exists()) {
                    Storage::disk('local')->delete($path);
                }
            } catch (Throwable) {
                // Unreferenced files can be handled by storage reconciliation.
            }
            throw $exception;
        }
    }
}

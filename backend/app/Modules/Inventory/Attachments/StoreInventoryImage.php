<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Attachments;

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

final class StoreInventoryImage
{
    public function __construct(private CommandRunner $commands, private InventoryAttachments $policy, private AuditWriter $audit) {}

    /** @return array<string, mixed> */
    public function handle(User $actor, UploadedFile $file, string $requestKey, string $siteId, string $purpose): array
    {
        $type = InventoryAttachments::type($purpose);
        Validator::make(['image' => $file, 'site_id' => $siteId, 'request_key' => $requestKey], [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=6000,max_height=6000'],
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
        ])->validate();
        $id = (string) Str::uuid();
        $directory = 'inventory/'.$type['segment'];
        $path = $directory.'/'.$id.'.'.$file->extension();
        $context = new CommandContext($actor->id, $type['operation'], $requestKey, $siteId);
        $fingerprint = hash_file('sha256', $file->getRealPath());
        if ($fingerprint === false) {
            throw new RuntimeException('Could not read inventory image contents.');
        }
        $payload = ['sha256' => $fingerprint, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()];
        try {
            return $this->commands->run($context, $payload, function () use ($actor, $file, $siteId, $purpose, $id, $directory, $path, $context, $type): array {
                Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
                if (! $this->policy->create($actor, $siteId, $purpose)) {
                    throw new AuthorizationException('Bạn không có quyền tải ảnh kho tại điểm này.');
                }
                if (Storage::disk('local')->putFileAs($directory, $file, basename($path)) === false) {
                    throw new RuntimeException('Could not persist private inventory image.');
                }
                $attachment = Attachment::query()->create(['id' => $id, 'owner_user_id' => $actor->id, 'site_id' => $siteId,
                    'purpose' => $purpose, 'disk' => 'local', 'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()]);
                $this->audit->record($context, 'inventory.image.stored', after: ['attachment_id' => $id, 'purpose' => $purpose,
                    'mime_type' => $attachment->mime_type, 'size' => $attachment->size], documentId: $id);

                return ['document_id' => $id, 'attachment_id' => $id, 'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size, 'url' => route('inventory.'.$type['segment'].'.show', $attachment)];
            }, function (array $result) use ($actor, $purpose): void {
                $attachment = Attachment::query()->whereKey($result['attachment_id'])->firstOrFail();
                if (! $this->policy->view($actor, $attachment, $purpose)) {
                    throw new AuthorizationException('Bạn không còn quyền xem ảnh kho này.');
                }
            });
        } catch (Throwable $exception) {
            // A failed response does not prove that the business transaction failed.
            try {
                if (! Attachment::query()->whereKey($id)->exists()) {
                    Storage::disk('local')->delete($path);
                }
            } catch (Throwable) {
                // Retain ambiguous writes for storage reconciliation.
            }
            throw $exception;
        }
    }
}

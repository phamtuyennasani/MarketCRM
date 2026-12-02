<?php

namespace App\Modules\Catalog;

use App\Models\Attachment;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Policies\AttachmentPolicy;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class StoreProductImage
{
    public function __construct(private CommandRunner $commands, private CatalogAccess $access, private AuditWriter $audit) {}

    /** @return array<string, mixed> */
    public function handle(User $actor, UploadedFile $file, string $requestKey): array
    {
        Validator::make(['image' => $file, 'request_key' => $requestKey], [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:max_width=6000,max_height=6000'],
            'request_key' => ['required', 'string', 'max:128', 'regex:/\A[\x21-\x7e]+\z/D'],
        ])->validate();
        $id = (string) Str::uuid();
        $path = 'catalog/'.$id.'.'.$file->extension();
        $context = new CommandContext($actor->id, 'catalog.product-image.store', $requestKey);
        $payload = ['sha256' => self::fingerprint($file), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()];
        try {
            return $this->commands->run($context, $payload, function () use ($actor, $file, $id, $path, $context): array {
                $this->access->authorizeWrite($actor->fresh(), CatalogKind::Products, true, null);
                if (Storage::disk('local')->putFileAs('catalog', $file, basename($path)) === false) {
                    throw new RuntimeException('Could not persist private image.');
                }
                $attachment = Attachment::query()->create(['id' => $id, 'owner_user_id' => $actor->id, 'site_id' => null,
                    'purpose' => 'PRODUCT_IMAGE', 'disk' => 'local', 'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize()]);
                $result = ['document_id' => $attachment->id, 'attachment_id' => $attachment->id, 'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size, 'url' => route('catalog.attachments.show', $attachment)];
                $this->audit->record($context, 'catalog.product-image.stored', after: ['attachment_id' => $attachment->id, 'mime_type' => $attachment->mime_type, 'size' => $attachment->size], documentId: $attachment->id);

                return $result;
            }, function (array $result) use ($actor): void {
                $currentActor = $actor->fresh();
                $attachment = Attachment::query()->whereKey($result['attachment_id'])->firstOrFail();
                $policy = app(AttachmentPolicy::class);
                if ($policy->view($currentActor, $attachment)) {
                    return;
                }
                foreach (app(Access::class)->sites($currentActor, false) as $site) {
                    if ($policy->view($currentActor, $attachment, $site->id)) {
                        return;
                    }
                }
                throw new AuthorizationException('Bạn không còn quyền xem ảnh này.');
            });
        } catch (Throwable $exception) {
            // Keep a private file if commit outcome cannot be determined; never remove a possibly committed image.
            try {
                if (! Attachment::query()->whereKey($id)->exists()) {
                    Storage::disk('local')->delete($path);
                }
            } catch (Throwable) {
                // Storage reconciliation can safely remove unreferenced private files later.
            }
            throw $exception;
        }
    }

    public static function fingerprint(UploadedFile $file): string
    {
        $hash = hash_file('sha256', $file->getRealPath());
        if ($hash === false) {
            throw new RuntimeException('Could not read image contents.');
        }

        return $hash;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Modules\Inventory\Attachments\InventoryAttachments;
use App\Modules\Inventory\Attachments\StoreInventoryImage;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InventoryImagesController extends Controller
{
    public function store(Request $request, StoreInventoryImage $store): JsonResponse
    {
        $purpose = $this->purpose($request);
        $key = IdempotencyKey::fromRequest($request);
        foreach (array_keys($request->all()) as $field) {
            if (! in_array($field, ['site_id', 'image', 'request_key'], true)) {
                throw ValidationException::withMessages([$field => 'Trường tải ảnh không được hỗ trợ.']);
            }
        }
        $values = $request->validate(['site_id' => ['required', 'uuid'], 'image' => ['required', 'file']]);
        $result = $store->handle($request->user(), $request->file('image'), $key, $values['site_id'], $purpose);

        return ApiResponse::command(new CommandContext($request->user()->id, InventoryAttachments::type($purpose)['operation'], $key, $values['site_id']), $result);
    }

    public function show(Request $request, Attachment $attachment, InventoryAttachments $policy): StreamedResponse
    {
        $purpose = $this->purpose($request);
        abort_unless($policy->view($request->user(), $attachment, $purpose), 403);
        $current = $attachment->fresh();
        $segment = InventoryAttachments::type($purpose)['segment'];
        $expected = '~\Ainventory/'.$segment.'/'.preg_quote($attachment->id, '~').'\.(?:jpg|jpeg|png|webp)\z~D';
        abort_unless($current && $current->disk === 'local' && preg_match($expected, $current->path) === 1
            && Storage::disk('local')->exists($current->path), 404);

        return Storage::disk('local')->response($current->path, null, [
            'Content-Type' => $current->mime_type, 'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function purpose(Request $request): string
    {
        // Route metadata is server-controlled and is never taken from input/query.
        $purpose = $request->route()?->defaults['inventory_image_purpose'] ?? null;
        abort_unless(is_string($purpose), 404);
        InventoryAttachments::type($purpose);

        return $purpose;
    }
}

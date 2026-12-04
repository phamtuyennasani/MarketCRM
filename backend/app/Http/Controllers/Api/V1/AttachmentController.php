<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Modules\Catalog\StoreProductImage;
use App\Modules\Identity\Access;
use App\Policies\AttachmentPolicy;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function store(Request $request, StoreProductImage $store): JsonResponse
    {
        $requestKey = IdempotencyKey::fromRequest($request);
        $request->validate(['image' => ['required', 'file']]);
        $result = $store->handle($request->user(), $request->file('image'), $requestKey);

        return ApiResponse::command(new CommandContext($request->user()->id, 'catalog.product-image.store', $requestKey), $result);
    }

    public function show(Request $request, Attachment $attachment, AttachmentPolicy $policy, Access $access): StreamedResponse
    {
        $siteId = $request->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? null;
        if ($siteId === null && ($request->is('crm/*') || $request->is('api/office/*'))) {
            $siteId = $attachment->site_id
                ?? $access->siteAccess($request->user(), activeOnly: false)->sitesWith(['catalog.view'])->first()?->id;
        }
        abort_unless($policy->view($request->user(), $attachment, $siteId), 403);
        abort_unless($attachment->disk === 'local' && str_starts_with($attachment->path, 'catalog/') && Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, null, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

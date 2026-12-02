<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Sales;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Modules\Sales\Attachments\SaleReturnAttachments;
use App\Modules\Sales\Attachments\StoreSaleReturnImage;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SaleReturnImagesController extends Controller
{
    public function store(Request $request, StoreSaleReturnImage $store): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        foreach (array_keys($request->all()) as $field) {
            if (! in_array($field, ['site_id', 'image', 'request_key'], true)) {
                throw ValidationException::withMessages([$field => 'Trường tải ảnh trả không được hỗ trợ.']);
            }
        }
        $values = $request->validate(['site_id' => ['required', 'uuid'], 'image' => ['required', 'file']]);
        $result = $store->handle($request->user(), $request->file('image'), $key, $values['site_id']);

        return ApiResponse::command(new CommandContext($request->user()->id, SaleReturnAttachments::OPERATION, $key, $values['site_id']), $result);
    }

    public function show(Request $request, Attachment $attachment, SaleReturnAttachments $policy): StreamedResponse
    {
        abort_unless($policy->view($request->user(), $attachment), 403);
        $current = $attachment->fresh();
        $expected = '~\A'.SaleReturnAttachments::DIRECTORY.'/'.preg_quote($attachment->id, '~').'\.(?:jpg|jpeg|png|webp)\z~D';
        abort_unless($current && $current->disk === 'local' && preg_match($expected, $current->path) === 1
            && Storage::disk('local')->exists($current->path), 404);

        return Storage::disk('local')->response($current->path, null, [
            'Content-Type' => $current->mime_type, 'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}

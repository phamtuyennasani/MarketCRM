<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Catalog\StoreProductImage;
use App\Support\Commands\CanonicalPayload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Validates the actual upload without storing an attachment or claiming a command. */
final readonly class ProductImageUploadIntent
{
    public const string OPERATION = 'catalog.product-image.store';

    public const int MAX_BYTES = 2097152;

    public function __construct(private ProductManagementAccess $access, private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $input
     * @return array{schema:int,actor_id:string,operation:string,file:array{sha256:string,mime_type:string,size:int},input_hash:string}
     */
    public function prepare(User $actor, array $input): array
    {
        $this->access->authorizeWrite($actor);
        try {
            if (count($input) !== 1 || ! array_key_exists('image', $input)) {
                throw ValidationException::withMessages(['image' => 'Chỉ gửi tệp ảnh sản phẩm cần tải lên.']);
            }
            Validator::make($input, [
                'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
            ], [
                'image.required' => 'Chọn ảnh sản phẩm.',
                'image.file' => 'Chọn một tệp ảnh hợp lệ.',
                'image.image' => 'Tệp được chọn không phải ảnh hợp lệ.',
                'image.mimes' => 'Chọn ảnh JPG, PNG hoặc WebP.',
                'image.max' => 'Ảnh sản phẩm không vượt quá 2MB.',
                'image.dimensions' => 'Chiều rộng và chiều cao ảnh không vượt quá 6.000 điểm ảnh.',
            ])->validate();
            $image = $input['image'];
            if (! $image instanceof UploadedFile || ! $image->isValid()) {
                throw ValidationException::withMessages(['image' => 'Không đọc được tệp ảnh. Vui lòng chọn lại.']);
            }
            // This is the native tuple, not the browser-provided Content-Type or filename.
            $mime = $image->getMimeType();
            $size = $image->getSize();
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
                || ! is_int($size) || $size < 1 || $size > self::MAX_BYTES) {
                throw ValidationException::withMessages(['image' => 'Chọn ảnh JPG, PNG hoặc WebP hợp lệ, tối đa 2MB.']);
            }
            $file = ['sha256' => StoreProductImage::fingerprint($image), 'mime_type' => $mime, 'size' => $size];

            return ['schema' => 1, 'actor_id' => $actor->id, 'operation' => self::OPERATION, 'file' => $file,
                'input_hash' => $this->canonical->hash(['site_id' => null, 'payload' => $file])];
        } finally {
            $this->access->authorizeWrite($actor);
        }
    }
}

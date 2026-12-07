<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestKeyConflict;
use DateTimeInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Throwable;

/** Original upload ACK proof. It never repairs a file, uploads again or links a Product. */
final readonly class ProductImageUploadResultLookup
{
    private const array RESULT_KEYS = ['document_id', 'attachment_id', 'mime_type', 'size', 'url'];

    private const array IMMUTABLE_ATTACHMENT = ['id', 'owner_user_id', 'site_id', 'purpose', 'disk', 'path', 'mime_type', 'size'];

    public function __construct(private ProductManagementAccess $access, private ReadSnapshot $snapshot,
        private CanonicalPayload $canonical, private ProductManagementUrls $urls) {}

    /** @param array<string,mixed> $input
     * @return array{status:int,body:array<string,mixed>}
     */
    public function read(User $actor, array $input): array
    {
        $scope = $this->access->scope($actor);
        $provedAttachment = null;
        try {
            $values = $this->query($input);
            $file = ['sha256' => $values['expected_sha256'], 'mime_type' => $values['expected_mime_type'], 'size' => $values['expected_size']];
            $expectedHash = $this->canonical->hash(['site_id' => null, 'payload' => $file]);
            if (! hash_equals($values['expected_input_hash'], $expectedHash)) {
                throw ValidationException::withMessages(['expected_input_hash' => 'Dấu kiểm ảnh không khớp nội dung yêu cầu gốc.']);
            }
            $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values): array {
                $claim = RequestResult::on($db->getName())->where('operation', ProductImageUploadIntent::OPERATION)
                    ->where('request_key', $values['request_key'])->where('actor_user_id', $actor->id)->whereNull('site_id')->first();
                if ($claim === null) {
                    return ['state' => 'missing'];
                }
                $claimHash = $claim->getAttribute('payload_hash');
                if (! is_string($claimHash) || ! hash_equals($claimHash, $values['expected_input_hash'])) {
                    return ['state' => 'conflict'];
                }
                if ($claim->posted_at === null) {
                    return ['state' => $claim->result_payload === null && $claim->result_reference === null ? 'pending' : 'unproven'];
                }
                $result = $claim->getAttribute('result_payload');
                if (! $this->result($result, $values) || $claim->result_reference !== $result['attachment_id']) {
                    return ['state' => 'unproven'];
                }
                $audits = AuditLog::on($db->getName())->where('operation', ProductImageUploadIntent::OPERATION)
                    ->where('request_key', $values['request_key'])->where('actor_user_id', $actor->id)->whereNull('site_id')->limit(3)->get();
                $stored = $audits->where('action', 'catalog.product-image.stored');
                $completed = $audits->where('action', 'command.completed');
                if ($audits->count() !== 2 || $stored->count() !== 1 || $completed->count() !== 1) {
                    return ['state' => 'unproven'];
                }
                $saved = $stored->first();
                $done = $completed->first();
                if (! $saved instanceof AuditLog || ! $done instanceof AuditLog
                    || $saved->document_id !== $result['attachment_id'] || $done->document_id !== $result['attachment_id']
                    || $saved->getAttribute('before_data') !== [] || $done->getAttribute('before_data') !== []
                    || ! $this->same($saved->getAttribute('after_data'), ['attachment_id' => $result['attachment_id'], 'mime_type' => $result['mime_type'], 'size' => $result['size']])
                    || ! $this->same($done->getAttribute('after_data'), ['document_id' => $result['attachment_id']])
                    || ! $this->clockOrder($saved, $claim, $done)) {
                    return ['state' => 'unproven'];
                }
                $attachment = Attachment::on($db->getName())->find($result['attachment_id']);
                $path = $attachment?->getAttribute('path');
                if ($attachment === null || $attachment->id !== $result['attachment_id'] || $attachment->owner_user_id !== $actor->id || $attachment->site_id !== null
                    || $attachment->purpose !== 'PRODUCT_IMAGE' || $attachment->disk !== 'local'
                    || $attachment->mime_type !== $result['mime_type'] || $attachment->size !== $result['size']
                    || ! is_string($path)
                    || preg_match('~\Acatalog/'.preg_quote($attachment->id, '~').'\.(?:jpg|jpeg|png|webp)\z~D', $path) !== 1) {
                    return ['state' => 'unproven'];
                }

                // AttachmentPolicy is current primary authorization, before private bytes are read.
                $this->access->authorizeImageRead($actor, $attachment);
                if (! $this->fileMatches($attachment, $values['expected_sha256'])) {
                    return ['state' => 'unproven'];
                }

                return ['state' => 'complete', 'result' => $result, 'attachment' => $attachment];
            });
            if ($captured['state'] === 'conflict') {
                throw new RequestKeyConflict;
            }
            if ($captured['state'] === 'missing') {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa tìm thấy lệnh tải ảnh gốc. Giữ nguyên yêu cầu để đối chiếu trước khi gửi lại.', 404);
            }
            if ($captured['state'] === 'pending') {
                return ['status' => 202, 'body' => ['operation' => ProductImageUploadIntent::OPERATION,
                    'request_key' => $values['request_key'], 'site_id' => null, 'status' => 'PROCESSING']];
            }
            if ($captured['state'] !== 'complete') {
                throw new DomainError('PRODUCT_IMAGE_RESULT_UNPROVEN', 'Chưa xác minh được kết quả hoặc tệp ảnh gốc. Giữ nguyên yêu cầu; chưa gửi lại hoặc gắn ảnh khác.', 422);
            }
            $provedAttachment = $captured['attachment'];
            $result = $captured['result'];
            // HTTP presentation follows proof; the original result and audits remain untouched.
            $result['url'] = $this->urls->office($result['url']);

            return ['status' => 200, 'body' => [...$result, 'operation' => ProductImageUploadIntent::OPERATION,
                'request_key' => $values['request_key'], 'site_id' => null]];
        } finally {
            $this->access->assertCurrent($actor, $scope);
            if ($provedAttachment instanceof Attachment) {
                $current = Attachment::on('mysql')->find($provedAttachment->id);
                if ($current === null || ! $this->same($this->attachmentFields($current), $this->attachmentFields($provedAttachment))) {
                    throw new DomainError('PRODUCT_IMAGE_RESULT_UNPROVEN', 'Thông tin ảnh đã thay đổi trong lúc đối chiếu. Giữ nguyên yêu cầu và tra cứu lại.', 422);
                }
                $this->access->authorizeImageRead($actor, $current);
            }
        }
    }

    /** @param array<string,mixed> $input
     * @return array{request_key:string,expected_input_hash:string,expected_sha256:string,expected_mime_type:string,expected_size:int}
     */
    private function query(array $input): array
    {
        $keys = ['request_key', 'expected_input_hash', 'expected_sha256', 'expected_mime_type', 'expected_size'];
        if (count($input) !== count($keys) || array_diff($keys, array_keys($input)) !== []) {
            throw ValidationException::withMessages(['request_key' => 'Tra cứu ảnh chỉ nhận dấu kiểm và mã của lệnh tải gốc.']);
        }
        if ((! is_int($input['expected_size']) && ! is_string($input['expected_size']))
            || preg_match('/\A[1-9][0-9]{0,6}\z/D', (string) $input['expected_size']) !== 1) {
            throw ValidationException::withMessages(['expected_size' => 'Kích thước ảnh gốc phải là số nguyên byte hợp lệ.']);
        }
        $values = Validator::make($input, [
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
            'expected_input_hash' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
            'expected_sha256' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
            'expected_mime_type' => ['required', 'string', Rule::in(['image/jpeg', 'image/png', 'image/webp'])],
            'expected_size' => ['required', 'integer', 'min:1', 'max:'.ProductImageUploadIntent::MAX_BYTES],
        ])->validate();

        return ['request_key' => $values['request_key'], 'expected_input_hash' => $values['expected_input_hash'],
            'expected_sha256' => $values['expected_sha256'], 'expected_mime_type' => $values['expected_mime_type'],
            'expected_size' => (int) $values['expected_size']];
    }

    /** @param array<string,mixed> $expected
     * @phpstan-assert-if-true array{document_id:string,attachment_id:string,mime_type:string,size:int,url:string} $value
     */
    private function result(mixed $value, array $expected): bool
    {
        return is_array($value) && count($value) === count(self::RESULT_KEYS) && array_diff(self::RESULT_KEYS, array_keys($value)) === []
            && is_string($value['document_id']) && Str::isUuid($value['document_id']) && $value['attachment_id'] === $value['document_id']
            && $value['mime_type'] === $expected['expected_mime_type'] && is_int($value['size']) && $value['size'] === $expected['expected_size']
            && is_string($value['url']) && $this->urls->validRawAttachmentUrl($value['url'], $value['attachment_id']);
    }

    /** @return array<string,mixed> */
    private function attachmentFields(Attachment $attachment): array
    {
        return $attachment->only(self::IMMUTABLE_ATTACHMENT);
    }

    private function clockOrder(AuditLog $stored, RequestResult $claim, AuditLog $completed): bool
    {
        $saved = $stored->getAttribute('recorded_at');
        $posted = $claim->getAttribute('posted_at');
        $done = $completed->getAttribute('recorded_at');

        return $saved instanceof DateTimeInterface && $posted instanceof DateTimeInterface && $done instanceof DateTimeInterface
            && $saved <= $posted && $posted <= $done;
    }

    private function fileMatches(Attachment $attachment, string $expectedSha): bool
    {
        try {
            $stream = Storage::disk('local')->readStream($attachment->path);
        } catch (Throwable) {
            return false;
        }
        if (! is_resource($stream)) {
            return false;
        }
        $digest = hash_init('sha256');
        $size = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                    return false;
                }
                $size += strlen($chunk);
                if ($size > 3145728 || $size > $attachment->size) {
                    return false;
                }
                hash_update($digest, $chunk);
            }

            return $size === $attachment->size && hash_equals($expectedSha, hash_final($digest));
        } catch (Throwable) {
            return false;
        } finally {
            fclose($stream);
        }
    }

    /** @param array<array-key,mixed> $expected */
    private function same(mixed $actual, array $expected): bool
    {
        try {
            return is_array($actual) && $this->canonical->hash($actual) === $this->canonical->hash($expected);
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\AuditLog;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestKeyConflict;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use Throwable;

/** Original ACK of the canonical Office site form; never replays a business command. */
final readonly class SiteSaveResultLookup
{
    public const string OPERATION = 'identity.site.save';

    private const array SITE_KEYS = ['code', 'name', 'location_note', 'is_active', 'version'];

    public function __construct(private Access $access, private ReadSnapshot $snapshot, private CanonicalPayload $canonical) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array{status:int,body:array<string,mixed>}
     */
    public function read(User $actor, array $filters): array
    {
        foreach (array_keys($filters) as $field) {
            if (! in_array($field, ['request_key', 'mode', 'target_id', 'expected_version', 'expected_input_hash'], true)) {
                throw ValidationException::withMessages([$field => 'Tra cứu lưu sạp không nhận trường này hoặc phạm vi sạp.']);
            }
        }
        $values = Validator::make($filters, [
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
            'mode' => ['required', Rule::in(['create', 'update'])],
            'target_id' => [Rule::requiredIf(($filters['mode'] ?? null) === 'update'), 'nullable', 'uuid'],
            'expected_version' => [Rule::requiredIf(($filters['mode'] ?? null) === 'update'), 'nullable', 'integer', 'min:1', 'max:4294967295'],
            'expected_input_hash' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
        ])->validate();
        $target = isset($values['target_id']) ? strtolower($values['target_id']) : null;
        $expectedVersion = isset($values['expected_version']) ? (int) $values['expected_version'] : null;
        if ($values['mode'] === 'create' && (array_key_exists('target_id', $filters) || array_key_exists('expected_version', $filters))) {
            throw ValidationException::withMessages(['mode' => 'Tạo sạp không có mã sạp đích hoặc phiên bản cũ.']);
        }
        $this->access->authorize($actor, 'identity.manage');
        try {
            $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values, $target, $expectedVersion): array {
                $claim = RequestResult::on($db->getName())->where('operation', self::OPERATION)
                    ->where('request_key', $values['request_key'])->where('actor_user_id', $actor->id)->whereNull('site_id')->first();
                if ($claim === null || ! preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash)) {
                    return ['state' => 'missing'];
                }
                if (! hash_equals($claim->payload_hash, $values['expected_input_hash'])) {
                    return ['state' => 'conflict'];
                }
                if ($claim->posted_at === null) {
                    return ['state' => $claim->result_payload === null && $claim->result_reference === null ? 'pending' : 'missing'];
                }
                $safe = $this->typedResult($claim, $values['mode'], $target, $expectedVersion);
                if ($safe === null) {
                    return ['state' => 'missing'];
                }
                $audits = AuditLog::on($db->getName())->where('actor_user_id', $actor->id)->whereNull('site_id')
                    ->where('operation', self::OPERATION)->where('request_key', $values['request_key'])->limit(3)->get();
                $saved = $audits->where('action', 'identity.site.saved');
                $completed = $audits->where('action', 'command.completed');
                if ($audits->count() !== 2 || $saved->count() !== 1 || $completed->count() !== 1) {
                    return ['state' => 'missing'];
                }
                $business = $saved->first();
                $done = $completed->first();
                $before = $business->getAttribute('before_data');
                $after = $business->getAttribute('after_data');
                if ($business->document_id !== $safe['document_id'] || $done->document_id !== $safe['document_id']
                    || $done->getAttribute('before_data') !== [] || ! $this->same($done->getAttribute('after_data'), ['document_id' => $safe['document_id']])
                    || ! $this->siteSnapshot($after) || $after['version'] !== $safe['version']) {
                    return ['state' => 'missing'];
                }
                if ($values['mode'] === 'create') {
                    if (! $this->same($before, array_fill_keys(self::SITE_KEYS, null))) {
                        return ['state' => 'missing'];
                    }
                } elseif (! $this->beforeSnapshot($before) || $before['version'] !== $expectedVersion) {
                    return ['state' => 'missing'];
                }

                // The new form always sends these four fields, plus version on PUT.
                // That fixed shape is reconstructible from the immutable native audit;
                // older callers that omit optional fields are not falsely claimed here.
                $body = ['code' => $after['code'], 'name' => $after['name'], 'location_note' => $after['location_note'], 'is_active' => $after['is_active']];
                if ($values['mode'] === 'update') {
                    $body['version'] = $expectedVersion;
                }
                $inputHash = $this->canonical->hash(['site_id' => null, 'payload' => ['id' => $target, 'data' => $body]]);
                if (! hash_equals($claim->payload_hash, $inputHash)
                    || ! Site::on($db->getName())->whereKey($safe['document_id'])->where('version', '>=', $safe['version'])->exists()) {
                    return ['state' => 'missing'];
                }

                return ['state' => 'complete', 'result' => $safe];
            });
        } catch (Throwable $error) {
            $this->access->authorize($actor, 'identity.manage');
            throw $error;
        }
        // Missing, pending and conflicting claims must not survive a concurrent
        // account/role revocation any more than a successful result can.
        $this->access->authorize($actor, 'identity.manage');
        if ($captured['state'] === 'conflict') {
            throw new RequestKeyConflict;
        }
        if ($captured['state'] === 'pending') {
            return ['status' => 202, 'body' => ['operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null, 'status' => 'PROCESSING']];
        }
        if ($captured['state'] !== 'complete') {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả lưu sạp xác định. Giữ nguyên mã yêu cầu và nội dung để tra lại.', 404);
        }

        return ['status' => 200, 'body' => [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null]];
    }

    /** @return array{document_id:string,version:int}|null */
    private function typedResult(RequestResult $claim, string $mode, ?string $target, ?int $expectedVersion): ?array
    {
        $value = $claim->getAttribute('result_payload');
        if (! is_array($value) || count($value) !== 2 || array_diff(['document_id', 'version'], array_keys($value)) !== []
            || ! is_string($value['document_id']) || ! Str::isUuid($value['document_id']) || $claim->result_reference !== $value['document_id']
            || ! is_int($value['version']) || $value['version'] < 1 || $value['version'] > 4294967295
            || ($mode === 'create' && $value['version'] !== 1)
            || ($mode === 'update' && ($expectedVersion === null || $value['document_id'] !== $target || $value['version'] !== $expectedVersion + 1))) {
            return null;
        }

        return ['document_id' => $value['document_id'], 'version' => $value['version']];
    }

    private function siteSnapshot(mixed $value): bool
    {
        return is_array($value) && count($value) === count(self::SITE_KEYS) && array_diff(self::SITE_KEYS, array_keys($value)) === []
            && is_string($value['code']) && preg_match('/\A[A-Z0-9_-]{1,40}\z/D', $value['code']) === 1
            && $this->text($value['name'], 160) && ($value['location_note'] === null || $this->text($value['location_note'], 500))
            && is_bool($value['is_active']) && is_int($value['version']) && $value['version'] >= 1 && $value['version'] <= 4294967295;
    }

    private function beforeSnapshot(mixed $value): bool
    {
        return is_array($value) && count($value) === count(self::SITE_KEYS) && array_diff(self::SITE_KEYS, array_keys($value)) === []
            && is_string($value['code']) && mb_strlen($value['code']) <= 40 && is_string($value['name']) && mb_strlen($value['name']) <= 160
            && ($value['location_note'] === null || (is_string($value['location_note']) && mb_strlen($value['location_note']) <= 500))
            && is_bool($value['is_active']) && is_int($value['version']) && $value['version'] >= 1 && $value['version'] <= 4294967295;
    }

    private function text(mixed $value, int $limit): bool
    {
        return is_string($value) && $value !== '' && Str::trim($value) === $value && mb_strlen($value) <= $limit;
    }

    /** @param array<array-key,mixed> $expected */
    private function same(mixed $value, array $expected): bool
    {
        try {
            return is_array($value) && $this->canonical->hash($value) === $this->canonical->hash($expected);
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }
    }
}

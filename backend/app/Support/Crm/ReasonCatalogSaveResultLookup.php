<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\AuditLog;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Audit\SecretRedactor;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestKeyConflict;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/** Original Reason result and canonical input proof; never writes or substitutes current metadata. */
final readonly class ReasonCatalogSaveResultLookup
{
    public const string OPERATION = 'catalog.reasons.save';

    private const array FIELDS = ['code', 'name', 'type', 'is_active'];

    private const array ENTRY_KEYS = ['id', ...self::FIELDS, 'version', 'created_at', 'updated_at'];

    public function __construct(private ReasonCatalogAccess $access, private ReadSnapshot $snapshot,
        private CanonicalPayload $canonical, private SecretRedactor $redactor) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array{status:int,body:array<string,mixed>}
     */
    public function read(User $actor, array $input): array
    {
        $scope = $this->access->scope($actor);
        try {
            $values = $this->query($input);
            $target = isset($values['target_id']) ? strtolower($values['target_id']) : null;
            $expectedVersion = isset($values['expected_version']) ? (int) $values['expected_version'] : null;
            $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values, $target, $expectedVersion): array {
                $claim = RequestResult::on($db->getName())->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                    ->where('actor_user_id', $actor->id)->whereNull('site_id')->first();
                if ($claim === null) {
                    return ['state' => 'missing'];
                }
                $claimHash = $claim->getAttribute('payload_hash');
                if (! is_string($claimHash) || preg_match('/\A[0-9a-f]{64}\z/D', $claimHash) !== 1) {
                    return ['state' => 'unproven'];
                }
                if (! hash_equals($claimHash, $values['expected_input_hash'])) {
                    return ['state' => 'conflict'];
                }
                if ($claim->posted_at === null) {
                    return ['state' => $claim->result_payload === null && $claim->result_reference === null ? 'pending' : 'unproven'];
                }
                $safe = $this->typedResult($claim, $values['mode'], $target, $expectedVersion);
                if ($safe === null) {
                    return ['state' => 'unproven'];
                }
                $audits = AuditLog::on($db->getName())->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                    ->where('actor_user_id', $actor->id)->whereNull('site_id')->limit(3)->get();
                $saved = $audits->where('action', 'catalog.reasons.saved');
                $completed = $audits->where('action', 'command.completed');
                if ($audits->count() !== 2 || $saved->count() !== 1 || $completed->count() !== 1) {
                    return ['state' => 'unproven'];
                }
                $business = $saved->first();
                $done = $completed->first();
                if (! $business instanceof AuditLog || ! $done instanceof AuditLog) {
                    return ['state' => 'unproven'];
                }
                $before = $business->getAttribute('before_data');
                if ($business->document_id !== $safe['document_id'] || $done->document_id !== $safe['document_id']
                    || $done->getAttribute('before_data') !== [] || ! $this->same($done->getAttribute('after_data'), ['document_id' => $safe['document_id']])
                    || ! $this->same($business->getAttribute('after_data'), $this->redactor->redact($safe['entry']))) {
                    return ['state' => 'unproven'];
                }
                if ($values['mode'] === 'create') {
                    if ($before !== []) {
                        return ['state' => 'unproven'];
                    }
                } elseif (! $this->entry($before) || $before['id'] !== $target || $before['version'] !== $expectedVersion) {
                    return ['state' => 'unproven'];
                }
                if (! $this->clockOrder($business, $safe['posted_at'], $claim, $done)) {
                    return ['state' => 'unproven'];
                }
                $fields = [];
                foreach (self::FIELDS as $field) {
                    $fields[$field] = $safe['entry'][$field];
                }
                $originalHash = $this->canonical->hash(['site_id' => null, 'payload' => [
                    'id' => $target, 'fields' => $fields, 'version' => $expectedVersion, 'confirm_duplicate_phone' => false,
                ]]);
                if (! hash_equals($claimHash, $originalHash)
                    || ! Reason::on($db->getName())->whereKey($safe['document_id'])->where('version', '>=', $safe['version'])->exists()) {
                    return ['state' => 'unproven'];
                }

                return ['state' => 'complete', 'result' => $safe];
            });
            if ($captured['state'] === 'conflict') {
                throw new RequestKeyConflict;
            }
            if ($captured['state'] === 'missing') {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa tìm thấy lệnh lưu lý do gốc. Giữ nguyên mã yêu cầu và nội dung để tra lại.', 404);
            }
            if ($captured['state'] === 'pending') {
                return ['status' => 202, 'body' => ['operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null, 'status' => 'PROCESSING']];
            }
            if ($captured['state'] !== 'complete') {
                throw new DomainError('REASON_SAVE_RESULT_UNPROVEN', 'Chưa xác minh được kết quả lưu lý do gốc. Giữ nguyên yêu cầu và tiếp tục tra cứu; chưa gửi lại.', 422);
            }

            return ['status' => 200, 'body' => [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null]];
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function query(array $input): array
    {
        foreach (array_keys($input) as $field) {
            if (! in_array($field, ['request_key', 'mode', 'target_id', 'expected_version', 'expected_input_hash'], true)) {
                throw ValidationException::withMessages([(string) $field => 'Tra cứu lưu lý do không nhận trường này hoặc phạm vi sạp.']);
            }
        }
        if (isset($input['expected_version']) && ((! is_int($input['expected_version']) && ! is_string($input['expected_version']))
            || preg_match('/\A[1-9][0-9]{0,9}\z/D', (string) $input['expected_version']) !== 1)) {
            throw ValidationException::withMessages(['expected_version' => 'Phiên bản cũ phải là số nguyên hợp lệ.']);
        }
        $values = Validator::make($input, [
            'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
            'mode' => ['required', 'string', Rule::in(['create', 'update'])],
            'target_id' => [Rule::requiredIf(($input['mode'] ?? null) === 'update'), 'nullable', 'uuid'],
            'expected_version' => [Rule::requiredIf(($input['mode'] ?? null) === 'update'), 'nullable', 'integer', 'min:1', 'max:4294967295'],
            'expected_input_hash' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
        ])->validate();
        if ($values['mode'] === 'create' && (array_key_exists('target_id', $input) || array_key_exists('expected_version', $input))) {
            throw ValidationException::withMessages(['mode' => 'Tạo lý do không có mã đích hoặc phiên bản cũ.']);
        }

        return $values;
    }

    /** @return array{document_id:string,status:string,version:int,posted_at:string,entry:array<string,mixed>}|null */
    private function typedResult(RequestResult $claim, string $mode, ?string $target, ?int $expectedVersion): ?array
    {
        $value = $claim->getAttribute('result_payload');
        if (! is_array($value) || ! $this->keys($value, ['document_id', 'status', 'version', 'posted_at', 'entry'])
            || ! is_string($value['document_id']) || ! Str::isUuid($value['document_id']) || $claim->result_reference !== $value['document_id']
            || ! $this->version($value['version']) || ! is_string($value['status']) || ! is_string($value['posted_at']) || ! $this->timestamp($value['posted_at'])
            || ! is_array($value['entry']) || ! $this->entry($value['entry'])
            || $value['entry']['id'] !== $value['document_id'] || $value['entry']['version'] !== $value['version']
            || $value['status'] !== ($value['entry']['is_active'] ? 'ACTIVE' : 'INACTIVE')
            || ($mode === 'create' && $value['version'] !== 1)
            || ($mode === 'update' && ($expectedVersion === null || $value['document_id'] !== $target || $value['version'] !== $expectedVersion + 1))) {
            return null;
        }

        return ['document_id' => $value['document_id'], 'status' => $value['status'], 'version' => $value['version'],
            'posted_at' => $value['posted_at'], 'entry' => $value['entry']];
    }

    /** @phpstan-assert-if-true array<string,mixed> $value */
    private function entry(mixed $value): bool
    {
        return is_array($value) && $this->keys($value, self::ENTRY_KEYS)
            && is_string($value['id']) && Str::isUuid($value['id'])
            && is_string($value['code']) && preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,39}\z/D', $value['code']) === 1
            && is_string($value['name']) && trim($value['name']) !== '' && mb_strlen($value['name']) <= 200
            && is_string($value['type']) && in_array($value['type'], ['WASTE', 'ADJUSTMENT'], true)
            && is_bool($value['is_active']) && $this->version($value['version'])
            && ($value['created_at'] === null || (is_string($value['created_at']) && $this->timestamp($value['created_at'])))
            && ($value['updated_at'] === null || (is_string($value['updated_at']) && $this->timestamp($value['updated_at'])));
    }

    /** @phpstan-assert-if-true int $value */
    private function version(mixed $value): bool
    {
        return is_int($value) && $value >= 1 && $value <= 4294967295;
    }

    private function timestamp(string $value): bool
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z\z/D', $value) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d\TH:i:s.u\Z') === $value;
    }

    private function clockOrder(AuditLog $saved, string $postedAt, RequestResult $claim, AuditLog $completed): bool
    {
        $savedAt = $saved->getAttribute('recorded_at');
        $claimedAt = $claim->getAttribute('posted_at');
        $completedAt = $completed->getAttribute('recorded_at');
        if (! $savedAt instanceof DateTimeInterface || ! $claimedAt instanceof DateTimeInterface || ! $completedAt instanceof DateTimeInterface) {
            return false;
        }
        $posted = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $postedAt, new DateTimeZone('UTC'));

        return $posted !== false && $savedAt <= $posted && $posted <= $claimedAt && $claimedAt <= $completedAt;
    }

    /**
     * @param  array<array-key,mixed>  $value
     * @param  list<string>  $expected
     */
    private function keys(array $value, array $expected): bool
    {
        return count($value) === count($expected) && array_diff($expected, array_keys($value)) === [];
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

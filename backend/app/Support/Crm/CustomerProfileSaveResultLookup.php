<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\AuditLog;
use App\Models\Customer;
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

/**
 * Read-only original customer ACK, bound to its full input hash and redacted
 * native audits. Phone/address are reconstructed from the original result entry,
 * never from the audit or current customer metadata.
 *
 * Clock proof requires the inclusive native order saved audit <= result posted_at
 * <= claim posted_at <= completed audit. Real SystemClock calls may differ in
 * microseconds; equality is never required. Out-of-order clock evidence fails
 * closed rather than certifying an unproven original timestamp.
 */
final readonly class CustomerProfileSaveResultLookup
{
    public const string OPERATION = 'catalog.customers.save';

    private const array FIELDS = ['code', 'name', 'phone', 'address', 'notes', 'type', 'is_active'];

    private const array ENTRY_KEYS = ['id', ...self::FIELDS, 'version', 'created_at', 'updated_at'];

    public function __construct(private CustomerProfileAccess $access, private ReadSnapshot $snapshot,
        private CanonicalPayload $canonical, private SecretRedactor $redactor) {}

    /** @param array<string,mixed> $input
     * @return array{status:int,body:array<string,mixed>}
     */
    public function read(User $actor, array $input): array
    {
        $scope = $this->access->scope($actor);
        try {
            foreach (array_keys($input) as $field) {
                if (! in_array($field, ['request_key', 'mode', 'target_id', 'expected_version', 'expected_input_hash', 'confirm_duplicate_phone'], true)) {
                    throw ValidationException::withMessages([(string) $field => 'Tra cứu lưu khách hàng không nhận trường này hoặc phạm vi sạp.']);
                }
            }
            if (! array_key_exists('confirm_duplicate_phone', $input)
                || ! in_array($input['confirm_duplicate_phone'], ['0', '1', 0, 1], true)) {
                throw ValidationException::withMessages(['confirm_duplicate_phone' => 'Giữ đúng xác nhận trùng số điện thoại của lệnh gốc (0 hoặc 1).']);
            }
            if (isset($input['expected_version']) && ((! is_int($input['expected_version']) && ! is_string($input['expected_version']))
                || preg_match('/\A[1-9][0-9]{0,9}\z/D', (string) $input['expected_version']) !== 1)) {
                throw ValidationException::withMessages(['expected_version' => 'Phiên bản cũ phải là số nguyên hợp lệ.']);
            }
            $values = Validator::make($input, [
                'request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D'],
                'mode' => ['required', 'string', Rule::in(['create', 'update'])],
                'confirm_duplicate_phone' => ['required', Rule::in(['0', '1'])],
                'target_id' => [Rule::requiredIf(($input['mode'] ?? null) === 'update'), 'nullable', 'uuid'],
                'expected_version' => [Rule::requiredIf(($input['mode'] ?? null) === 'update'), 'nullable', 'integer', 'min:1', 'max:4294967295'],
                'expected_input_hash' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/D'],
            ])->validate();
            if ($values['mode'] === 'create' && (array_key_exists('target_id', $input) || array_key_exists('expected_version', $input))) {
                throw ValidationException::withMessages(['mode' => 'Tạo khách hàng không có mã đích hoặc phiên bản cũ.']);
            }
            $target = isset($values['target_id']) ? strtolower($values['target_id']) : null;
            $expectedVersion = isset($values['expected_version']) ? (int) $values['expected_version'] : null;
            $confirmedDuplicate = (string) $values['confirm_duplicate_phone'] === '1';
            $captured = $this->snapshot->run(function (Connection $db) use ($actor, $values, $target, $expectedVersion, $confirmedDuplicate): array {
                $claim = RequestResult::on($db->getName())->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                    ->where('actor_user_id', $actor->id)->whereNull('site_id')->first();
                if ($claim === null || preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash) !== 1) {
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
                $audits = AuditLog::on($db->getName())->where('operation', self::OPERATION)->where('request_key', $values['request_key'])
                    ->where('actor_user_id', $actor->id)->whereNull('site_id')->limit(3)->get();
                $saved = $audits->where('action', 'catalog.customers.saved');
                $completed = $audits->where('action', 'command.completed');
                if ($audits->count() !== 2 || $saved->count() !== 1 || $completed->count() !== 1) {
                    return ['state' => 'missing'];
                }
                $business = $saved->first();
                $done = $completed->first();
                if (! $business instanceof AuditLog || ! $done instanceof AuditLog) {
                    return ['state' => 'missing'];
                }
                $before = $business->getAttribute('before_data');
                if ($business->document_id !== $safe['document_id'] || $done->document_id !== $safe['document_id']
                    || $done->getAttribute('before_data') !== [] || ! $this->same($done->getAttribute('after_data'), ['document_id' => $safe['document_id']])
                    || ! $this->same($business->getAttribute('after_data'), $this->redactor->redact($safe['entry']))) {
                    return ['state' => 'missing'];
                }
                if ($values['mode'] === 'create') {
                    if ($before !== []) {
                        return ['state' => 'missing'];
                    }
                } elseif (! $this->entry($before, true) || $before['id'] !== $target || $before['version'] !== $expectedVersion) {
                    return ['state' => 'missing'];
                }
                if (! $this->clockOrder($business, $safe['posted_at'], $claim, $done)) {
                    return ['state' => 'missing'];
                }

                $fields = [];
                foreach (self::FIELDS as $field) {
                    $fields[$field] = $safe['entry'][$field];
                }
                $inputHash = $this->canonical->hash(['site_id' => null, 'payload' => [
                    'id' => $target, 'fields' => $fields, 'version' => $expectedVersion, 'confirm_duplicate_phone' => $confirmedDuplicate,
                ]]);
                if (! hash_equals($claim->payload_hash, $inputHash)
                    || ! Customer::on($db->getName())->whereKey($safe['document_id'])->where('version', '>=', $safe['version'])->exists()) {
                    return ['state' => 'missing'];
                }

                return ['state' => 'complete', 'result' => $safe];
            });
            if ($captured['state'] === 'conflict') {
                throw new RequestKeyConflict;
            }
            if ($captured['state'] === 'pending') {
                return ['status' => 202, 'body' => ['operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null, 'status' => 'PROCESSING']];
            }
            if ($captured['state'] !== 'complete') {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả lưu khách hàng xác định. Giữ nguyên mã yêu cầu và nội dung để tra lại.', 404);
            }

            return ['status' => 200, 'body' => [...$captured['result'], 'operation' => self::OPERATION, 'request_key' => $values['request_key'], 'site_id' => null]];
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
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
    private function entry(mixed $value, bool $redacted = false): bool
    {
        if (! is_array($value) || ! $this->keys($value, self::ENTRY_KEYS)
            || ! is_string($value['id']) || ! Str::isUuid($value['id'])
            || ! is_string($value['code']) || preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,39}\z/D', $value['code']) !== 1
            || ! is_string($value['name']) || trim($value['name']) === '' || mb_strlen($value['name']) > 200
            || ! is_bool($value['is_active']) || ! $this->version($value['version'])
            || ! is_string($value['type']) || ! in_array($value['type'], ['WHOLESALE', 'RETAIL'], true)
            || ! $this->nullableText($value['notes'], 5000)
            || ($value['created_at'] !== null && (! is_string($value['created_at']) || ! $this->timestamp($value['created_at'])))
            || ($value['updated_at'] !== null && (! is_string($value['updated_at']) || ! $this->timestamp($value['updated_at'])))) {
            return false;
        }
        if ($redacted) {
            return $value['phone'] === '[REDACTED]' && $value['address'] === '[REDACTED]';
        }

        return $this->nullableText($value['address'], 500) && $this->nullableText($value['phone'], 32)
            && ($value['phone'] === null || $value['phone'] === '' || preg_match('/\A[0-9+().\s-]+\z/uD', $value['phone']) === 1);
    }

    /** @phpstan-assert-if-true int $value */
    private function version(mixed $value): bool
    {
        return is_int($value) && $value >= 1 && $value <= 4294967295;
    }

    /** @phpstan-assert-if-true string|null $value */
    private function nullableText(mixed $value, int $max): bool
    {
        return $value === null || (is_string($value) && mb_strlen($value) <= $max);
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

    /** @param array<array-key,mixed> $value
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

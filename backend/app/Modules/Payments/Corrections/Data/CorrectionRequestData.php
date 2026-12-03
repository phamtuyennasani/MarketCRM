<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Data;

use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Errors\DomainError;

final readonly class CorrectionRequestData
{
    /**
     * @param  array<string,mixed>  $values
     */
    private function __construct(public array $values) {}

    /**
     * @param  array<string,mixed>  $input
     */
    public static function from(array $input): self
    {
        $kind = $input['kind'] ?? null;
        $common = ['schema', 'kind', 'receipt_id', 'expected_source_version', 'expected_shift_id', 'selected_segment_id', 'reason', 'evidence_refs'];
        $extra = match ($kind) {
            'CUSTOMER' => ['correction_amount', 'correct_customer_id'],
            'AMOUNT' => ['amount_tendered', 'actual_historical_change', 'recipient_reference'],
            default => throw new DomainError('CORRECTION_INPUT_INVALID', 'Chọn loại sửa được hỗ trợ.', 422),
        };
        $allowed = [...$common, ...$extra];
        $valid = array_diff(array_keys($input), $allowed) === [] && array_diff($allowed, array_keys($input)) === []
            && ($input['schema'] ?? null) === 1 && Guard::uuid($input['receipt_id'] ?? null) && Guard::uuid($input['expected_shift_id'] ?? null)
            && is_int($input['expected_source_version'] ?? null) && $input['expected_source_version'] >= 1 && $input['expected_source_version'] <= 4294967295
            && (($input['selected_segment_id'] ?? null) === null || Guard::uuid($input['selected_segment_id']))
            && is_string($input['reason'] ?? null) && trim($input['reason']) !== '' && mb_strlen($input['reason']) <= 2000
            && is_array($input['evidence_refs'] ?? null) && array_is_list($input['evidence_refs']) && count($input['evidence_refs']) <= 20;
        if (! $valid) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Dữ liệu sửa không đúng định dạng hoặc chứa trường không được hỗ trợ.', 422);
        }
        foreach ($input['evidence_refs'] as $id) {
            if (! Guard::uuid($id)) {
                throw new DomainError('CORRECTION_INPUT_INVALID', 'Chứng cứ phải là định danh tệp đã tải hợp lệ.', 422);
            }
        }
        if (count(array_unique($input['evidence_refs'])) !== count($input['evidence_refs'])) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Không chọn chứng cứ trùng.', 422);
        }
        if ($kind === 'CUSTOMER') {
            self::money($input['correction_amount']);
            if ($input['correction_amount'] === '0' || ! Guard::uuid($input['correct_customer_id']) || $input['selected_segment_id'] === null) {
                throw new DomainError('CORRECTION_INPUT_INVALID', 'Chọn phần thu, khách đúng và số tiền sửa dương.', 422);
            }
        } else {
            self::money($input['amount_tendered']);
            self::money($input['actual_historical_change']);
            $reference = $input['recipient_reference'];
            if ($reference !== null && (! is_string($reference) || trim($reference) === '' || mb_strlen($reference) > 191)) {
                throw new DomainError('CORRECTION_INPUT_INVALID', 'Thông tin người nhận hoàn không hợp lệ.', 422);
            }
            $input['recipient_reference'] = $reference === null ? null : trim($reference);
        }
        $input['reason'] = trim($input['reason']);
        sort($input['evidence_refs'], SORT_STRING);

        return new self($input);
    }

    /**
     * @return array<string,mixed>
     */
    public function payload(): array
    {
        return $this->values;
    }

    private static function money(mixed $value): void
    {
        if (! is_string($value) || preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/D', $value) !== 1) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Tiền phải là chuỗi số nguyên đồng không âm trong giới hạn lưu trữ.', 422);
        }
    }
}

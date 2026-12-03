<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Http;

use App\Modules\Payments\Corrections\Data\CorrectionApprovalData;
use App\Modules\Payments\Corrections\Data\CorrectionRejectionData;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Support\Errors\DomainError;

/** Route identities and validated idempotency transport are separate from the strict domain payload. */
final class CorrectionHttpInput
{
    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function request(array $body, string $receiptId, string $kind, bool $posting = false): array
    {
        if (array_key_exists('receipt_id', $body) || array_key_exists('kind', $body)) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Nguồn và loại sửa được xác định bởi đường dẫn.', 422);
        }
        $token = self::token($body, $posting);
        $data = CorrectionRequestData::from([...$body, 'receipt_id' => $receiptId, 'kind' => $kind]);

        return [...$data->payload(), ...($posting ? ['preview_token' => $token] : [])];
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function approval(array $body, string $correctionId, bool $posting = false): array
    {
        if (array_key_exists('correction_id', $body)) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Hồ sơ duyệt được xác định bởi đường dẫn.', 422);
        }
        $token = self::token($body, $posting);
        $data = CorrectionApprovalData::from([...$body, 'correction_id' => $correctionId]);

        return [...$data->payload(), ...($posting ? ['preview_token' => $token] : [])];
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function reject(array $body, string $correctionId): array
    {
        if (array_key_exists('correction_id', $body)) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Hồ sơ từ chối được xác định bởi đường dẫn.', 422);
        }

        return CorrectionRejectionData::from([...$body, 'correction_id' => $correctionId])->payload();
    }

    /** @param array<string,mixed> $body */
    private static function token(array &$body, bool $posting): ?string
    {
        if (! $posting && array_key_exists('preview_token', $body)) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Bản xem trước không nhận token xác nhận.', 422);
        }
        $token = $body['preview_token'] ?? null;
        unset($body['preview_token']);
        if ($posting && (! is_string($token) || $token === '' || strlen($token) > 16384)) {
            throw new DomainError('CORRECTION_INPUT_INVALID', 'Cần token bản xem trước đã xác nhận.', 422);
        }

        return $token;
    }
}

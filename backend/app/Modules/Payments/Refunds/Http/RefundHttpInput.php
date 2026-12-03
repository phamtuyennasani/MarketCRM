<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Http;

use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Support\Errors\DomainError;

/** Only path identities and confirmed opaque preview tokens are added to strict public DTOs. */
final class RefundHttpInput
{
    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function registration(array $body, string $kind, string $sourceId): array
    {
        self::rejectPathFields($body, ['source_kind', 'source_id']);

        return ReturnRegistrationData::from([...$body, 'source_kind' => $kind, 'source_id' => $sourceId])->payload();
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function approval(array $body, string $resolutionId, bool $posting = false): array
    {
        self::rejectPathFields($body, ['resolution_id']);
        $token = self::token($body, $posting);
        $data = ReturnApprovalData::from([...$body, 'resolution_id' => $resolutionId])->payload();

        return [...$data, ...($posting ? ['preview_token' => $token] : [])];
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function intent(array $body, string $obligationId, bool $posting = false): array
    {
        self::rejectPathFields($body, ['obligation_id']);
        $token = self::token($body, $posting);
        $data = PayoutIntentData::from([...$body, 'obligation_id' => $obligationId])->payload();

        return [...$data, ...($posting ? ['preview_token' => $token] : [])];
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function confirmation(array $body, string $obligationId, string $intentId): array
    {
        self::rejectPathFields($body, ['obligation_id', 'payout_intent_id']);

        return PayoutConfirmationData::from([...$body, 'obligation_id' => $obligationId, 'payout_intent_id' => $intentId])->payload();
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function cancellation(array $body, string $intentId): array
    {
        self::rejectPathFields($body, ['payout_intent_id']);

        return PayoutCancellationData::from([...$body, 'payout_intent_id' => $intentId])->payload();
    }

    /** @param array<string,mixed> $body
     * @param  list<string>  $fields
     */
    private static function rejectPathFields(array $body, array $fields): void
    {
        if (array_intersect(array_keys($body), $fields) !== []) {
            throw new DomainError('REFUND_INPUT_INVALID', 'Nguồn xử lý được xác định bởi đường dẫn, không được gửi lại trong nội dung.', 422);
        }
    }

    /** @param array<string,mixed> $body */
    private static function token(array &$body, bool $posting): ?string
    {
        if (! $posting && array_key_exists('preview_token', $body)) {
            throw new DomainError('REFUND_INPUT_INVALID', 'Bản xem trước không nhận token xác nhận.', 422);
        }
        $token = $body['preview_token'] ?? null;
        unset($body['preview_token']);
        if ($posting && (! is_string($token) || $token === '' || strlen($token) > 16384)) {
            throw new DomainError('REFUND_INPUT_INVALID', 'Cần token của bản xem trước đã xác nhận.', 422);
        }

        return $token;
    }
}

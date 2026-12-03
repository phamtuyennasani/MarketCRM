<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Http;

use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Support\Errors\DomainError;

/** Route scope is authoritative even when a client echoes the same identifier. */
final class CashCloseHttpInput
{
    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function count(array $body, string $countId, string $verb): array
    {
        self::reject($body, ['cash_count_id']);

        return CashCloseInput::count([...$body, 'cash_count_id' => $countId], $verb);
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function handover(array $body, string $id, string $verb): array
    {
        $field = $verb === 'create' ? 'cash_count_id' : 'handover_id';
        self::reject($body, [$field]);

        return CashCloseInput::handover([...$body, $field => $id], $verb);
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function line(array $body, string $lineId, string $verb): array
    {
        self::reject($body, ['handover_line_id']);

        return CashCloseInput::line([...$body, 'handover_line_id' => $lineId], $verb);
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function createMovement(array $body, string $siteId, string $sessionId, bool $posting = false): array
    {
        self::reject($body, ['site_id', 'cash_session_id']);
        $token = self::token($body, $posting);
        $input = CreateCashFundMovementData::from([...$body, 'site_id' => $siteId, 'cash_session_id' => $sessionId])->payload();

        return [...$input, ...($posting ? ['preview_token' => $token] : [])];
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function confirmMovement(array $body, string $id, bool $posting = false): array
    {
        self::reject($body, ['movement_id']);
        $token = self::token($body, $posting);
        $input = ConfirmCashFundMovementData::from([...$body, 'movement_id' => $id])->payload();

        return [...$input, ...($posting ? ['preview_token' => $token] : [])];
    }

    /** @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public static function cancelMovement(array $body, string $id): array
    {
        self::reject($body, ['movement_id']);

        return CancelCashFundMovementData::from([...$body, 'movement_id' => $id])->payload();
    }

    /** @param array<string,mixed> $body
     * @param  list<string>  $fields
     */
    private static function reject(array $body, array $fields): void
    {
        if (array_intersect(array_keys($body), $fields) !== []) {
            throw new DomainError('CASH_CLOSE_INPUT_INVALID', 'Chứng từ được xác định bởi đường dẫn, không được gửi lại trong nội dung.', 422);
        }
    }

    /** @param array<string,mixed> $body */
    private static function token(array &$body, bool $posting): ?string
    {
        if (! $posting && array_key_exists('preview_token', $body)) {
            throw new DomainError('CASH_CLOSE_INPUT_INVALID', 'Bản xem trước không nhận token xác nhận.', 422);
        }
        $token = $body['preview_token'] ?? null;
        unset($body['preview_token']);
        if ($posting && (! is_string($token) || $token === '' || strlen($token) > 16384)) {
            throw new DomainError('CASH_CLOSE_INPUT_INVALID', 'Cần token của bản xem trước đã xác nhận.', 422);
        }

        return $token;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Data;

use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use DateTimeZone;

/** One pure historical result allowlist shared by the writer, replay lookup and source proof. */
final class CorrectionCommandResult
{
    /** @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    public static function fromSourceFacts(array $source, string $operation): array
    {
        [$status, $version, $decision] = match ($operation) {
            CorrectionSourceProof::CREATE => ['PENDING_APPROVAL', 1, null],
            CorrectionSourceProof::APPROVE => ['POSTED', 2, $source['approved_at'] ?? null],
            CorrectionSourceProof::REJECT => ['REJECTED', 2, $source['rejected_at'] ?? null],
            default => throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa tìm thấy kết quả yêu cầu sửa phiếu.', 404),
        };
        foreach (['id', 'receipt_id', 'site_id'] as $field) {
            Guard::check(Guard::uuid($source[$field] ?? null), 'CORRECTION_RESULT_SCOPE');
        }
        Guard::check(in_array($source['kind'] ?? null, ['AMOUNT', 'CUSTOMER'], true), 'CORRECTION_RESULT_KIND');
        Guard::version($source['source_version'] ?? null);
        if ($operation === CorrectionSourceProof::APPROVE) {
            Guard::check(($source['result_source_version'] ?? null) === $source['source_version'] + 1, 'CORRECTION_RESULT_SOURCE_VERSION');
        }

        return ['document_id' => $source['id'], 'type' => 'SETTLEMENT_CORRECTION', 'correction_id' => $source['id'],
            'receipt_id' => $source['receipt_id'], 'site_id' => $source['site_id'], 'kind' => $source['kind'],
            'status' => $status, 'version' => $version, 'source_version' => $source['source_version'],
            'result_source_version' => $operation === CorrectionSourceProof::APPROVE ? $source['result_source_version'] : null,
            'requested_at' => self::timestamp($source['requested_at'] ?? null),
            'decision_at' => $operation === CorrectionSourceProof::CREATE ? null : self::timestamp($decision)];
    }

    private static function timestamp(mixed $value): string
    {
        Guard::check(is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/D', $value) === 1,
            'CORRECTION_RESULT_TIMESTAMP');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $value, new DateTimeZone('UTC'));
        Guard::check($date !== false && $date->format('Y-m-d H:i:s.u') === $value, 'CORRECTION_RESULT_TIMESTAMP');

        return $date->format('Y-m-d\TH:i:s.u\Z');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Data;

use DateTimeImmutable;
use DateTimeZone;

final class CutoverResults
{
    public const string PREPARE = 'payments.cutover.prepare';

    public const string FREEZE = 'payments.cutover.freeze';

    public const string ACTIVATE = 'payments.cutover.activate';

    /** @param array<string,mixed> $batch
     * @return array<string,mixed> */
    public static function fromSourceFacts(array $batch, string $operation, int $settingVersion): array
    {
        $version = match ($operation) {
            self::PREPARE => 1, self::FREEZE => 2, self::ACTIVATE => 3,
            default => throw new \LogicException('Unsupported cutover operation.')
        };
        $result = ['schema' => 1, 'operation' => $operation, 'document_type' => 'RECEIVABLE_CUTOVER', 'document_id' => $batch['id'],
            'site_id' => $batch['site_id'], 'code' => $batch['code'], 'state' => match ($version) {
                1 => 'PREPARING', 2 => 'LEGACY_FROZEN', 3 => 'ACTIVE'
            },
            'version' => $version, 'setting_version' => $settingVersion];
        if ($version >= 2) {
            $result += ['final_cutoff_at' => self::utc($batch['final_cutoff_at']), 'legacy_shift_id' => $batch['legacy_shift_id'],
                'legacy_close_snapshot_id' => $batch['legacy_close_snapshot_id'], 'legacy_basis_fingerprint' => $batch['legacy_basis_fingerprint']];
        }
        if ($version === 3) {
            $result += ['activation_epoch_id' => $batch['activation_epoch_id'], 'effective_business_period_id' => $batch['effective_business_period_id'],
                'activated_at' => self::utc($batch['activated_at'])];
        }

        return $result;
    }

    public static function utc(string $value): string
    {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}

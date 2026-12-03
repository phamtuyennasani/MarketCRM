<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Services;

use App\Modules\Payments\CashClose\Services\CashCloseRows;
use App\Modules\Payments\Cutover\Data\CutoverResults as Results;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

final class CutoverState
{
    public function __construct(private CashCloseRows $rows, private LegacySnapshotProof $legacy, private CanonicalPayload $canonical,
        private PaymentRuntime $runtime) {}

    /** @return array{batch:array<string,mixed>,setting:array<string,mixed>,legacy_basis:?array<string,mixed>,claims:list<array<string,mixed>>} */
    public function read(string $id, string $connection = 'mysql_report', bool $lock = false): array
    {
        return $this->verify($id, $connection, $lock);
    }

    /** The only pending exemption is the caller's exact, current CommandRunner claim.
     * @return array{batch:array<string,mixed>,setting:array<string,mixed>,legacy_basis:?array<string,mixed>,claims:list<array<string,mixed>>} */
    public function assertPosting(string $id, CommandContext $context): array
    {
        self::check(DB::transactionLevel() > 0 && in_array($context->operation, CutoverResultLookup::OPERATIONS, true), 'CUTOVER_CURRENT_CLAIM');

        return $this->verify($id, 'mysql', true, $context);
    }

    /** @return array{batch:array<string,mixed>,setting:array<string,mixed>,legacy_basis:?array<string,mixed>,claims:list<array<string,mixed>>} */
    private function verify(string $id, string $connection, bool $lock, ?CommandContext $current = null): array
    {
        $this->runtime->assertFull();
        $batch = $this->rows->row('receivable_cutover_batches', $id, $connection, $lock);
        $settingRaw = DB::connection($connection)->table('site_payment_settings')->where('site_id', $batch['site_id'])->when($lock, fn ($q) => $q->lockForUpdate())->first();
        self::check($settingRaw !== null, 'CUTOVER_SETTING_PROOF');
        $setting = (array) $settingRaw;
        $setting['version'] = (int) $setting['version'];
        $setting['enabled'] = (bool) $setting['enabled'];
        $phase = match ($batch['state']) {
            'PREPARING' => 1, 'LEGACY_FROZEN' => 2, 'ACTIVE' => 3,
            default => throw new DomainError('CUTOVER_STATE_PROOF', 'Trạng thái chuyển sổ không có chứng cứ công khai.', 409)
        };
        self::check($batch['version'] === $phase && $setting['cutover_batch_id'] === $id && $setting['site_id'] === $batch['site_id']
            && $setting['enabled'] === ($phase === 3) && $setting['version'] >= $phase, 'CUTOVER_SETTING_PROOF');
        $initialSettingVersion = $setting['version'] - ($phase - 1);
        $basis = $phase >= 2 ? $this->legacy->read($batch['legacy_close_snapshot_id'], $batch['site_id'], $connection, $lock) : null;
        if ($basis !== null) {
            self::check($basis['shift']['id'] === $batch['legacy_shift_id'] && $basis['shift']['business_period_id'] === $batch['legacy_business_period_id']
                && $basis['fingerprint'] === $batch['legacy_basis_fingerprint'] && Results::utc($batch['final_cutoff_at']) === Results::utc($batch['frozen_at'])
                && Results::utc($basis['claim']['posted_at']) <= Results::utc($batch['frozen_at']), 'CUTOVER_LEGACY_BASIS_PROOF');
        }
        if ($phase === 3) {
            self::check($setting['activation_epoch_id'] === $batch['activation_epoch_id'] && $setting['activated_by'] === $batch['activated_by']
                && Results::utc($setting['activated_at']) === Results::utc($batch['activated_at']), 'CUTOVER_ACTIVATION_PROOF');
        } else {
            self::check($setting['activation_epoch_id'] === null && $setting['activated_by'] === null && $setting['activated_at'] === null, 'CUTOVER_ACTIVATION_PROOF');
        }
        $claims = [];
        foreach ([Results::PREPARE, Results::FREEZE, Results::ACTIVATE] as $offset => $operation) {
            if ($offset + 1 > $phase) {
                break;
            }
            $owner = $batch[match ($operation) {
                Results::PREPARE => 'created_by', Results::FREEZE => 'frozen_by', default => 'activated_by'
            }];
            $found = $this->rows->read('request_results', $connection, ['operation' => $operation, 'site_id' => $batch['site_id'], 'result_reference' => $id], $lock);
            $pending = $current !== null && $current->operation === $operation;
            if ($pending) {
                self::check($current->siteId === $batch['site_id'] && $current->actorUserId === $owner && $offset + 1 === $phase && $found === [], 'CUTOVER_CURRENT_CLAIM');
                $found = $this->rows->read('request_results', $connection, ['operation' => $operation, 'request_key' => $current->requestKey], $lock);
            }
            self::check(count($found) === 1, 'CUTOVER_CLAIM_PROOF');
            $claim = $found[0];
            $payload = $this->payload($batch, $operation, $initialSettingVersion);
            $expected = Results::fromSourceFacts($batch, $operation, $initialSettingVersion + $offset);
            self::check($claim['actor_user_id'] === $owner && $claim['site_id'] === $batch['site_id']
                && $claim['payload_hash'] === $this->canonical->hash(['site_id' => $batch['site_id'], 'payload' => $payload]), 'CUTOVER_CLAIM_PROOF');
            if ($pending) {
                self::check($claim['posted_at'] === null && $claim['result_reference'] === null && $claim['result_payload'] === null, 'CUTOVER_CURRENT_CLAIM');
            } else {
                self::check($claim['posted_at'] !== null && is_array($claim['result_payload'])
                    && $this->canonical->hash($claim['result_payload']) === $this->canonical->hash($expected), 'CUTOVER_CLAIM_PROOF');
            }
            $claims[] = $claim;
        }

        return ['batch' => $batch, 'setting' => $setting, 'legacy_basis' => $basis, 'claims' => $claims];
    }

    /** @param array<string,mixed> $batch
     * @return array<string,mixed> */
    private function payload(array $batch, string $operation, int $initialSettingVersion): array
    {
        if ($operation === Results::PREPARE) {
            return ['site_id' => $batch['site_id'], 'code' => $batch['code'], 'proposed_cutoff_at' => $batch['proposed_cutoff_at'] === null ? null : Results::utc($batch['proposed_cutoff_at']), 'source_note' => $batch['source_note']];
        }
        $payload = ['site_id' => $batch['site_id'], 'cutover_batch_id' => $batch['id'], 'expected_batch_version' => $operation === Results::FREEZE ? 1 : 2,
            'expected_setting_version' => $initialSettingVersion + ($operation === Results::FREEZE ? 0 : 1)];

        return $payload + ($operation === Results::FREEZE ? ['legacy_shift_id' => $batch['legacy_shift_id'], 'legacy_close_snapshot_id' => $batch['legacy_close_snapshot_id']]
            : ['effective_business_period_id' => $batch['effective_business_period_id']]) + ['expected_basis_fingerprint' => $batch['legacy_basis_fingerprint']];
    }

    public static function check(bool $condition, string $code): void
    {
        if (! $condition) {
            throw new DomainError($code, 'Căn cứ chuyển sổ không khớp trạng thái đã xác nhận.', 409);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use DateTimeZone;

/** Pure reconstruction of the two supported, immutable opening command contracts. */
final class ShiftOpeningClaim
{
    public function __construct(private CanonicalPayload $canonical) {}

    /** @param array<string,mixed> $shift
     * @param array<string,mixed> $cash
     * @param list<string> $inputSourceIds
     * @return array<string,mixed> */
    public function publicPayload(array $shift, array $cash, array $inputSourceIds): array
    {
        sort($inputSourceIds, SORT_STRING);

        return ['business_period_id' => $shift['business_period_id'], 'site_id' => $shift['site_id'],
            'responsible_user_id' => $shift['responsible_user_id'],
            'opening' => ['opening_amount' => $cash['opening_amount'], 'cash_source_ids' => $inputSourceIds]];
    }

    /** @param array<string,mixed> $cash
     * @param array{balance:string,version:int,sequence:string} $prefix
     * @return array<string,mixed> */
    public function cashResult(array $cash, array $prefix): array
    {
        $this->check($prefix['version'] === 1 && $prefix['sequence'] === '1' && $prefix['balance'] === $cash['opening_amount']);

        return ['document_id' => $cash['id'], 'type' => 'CASH_SESSION', 'cash_session_id' => $cash['id'], 'site_id' => $cash['site_id'],
            'shift_id' => $cash['shift_id'], 'business_period_id' => $cash['business_period_id'], 'responsible_user_id' => $cash['responsible_user_id'],
            'state' => 'OPEN', 'version' => 1, 'opening_amount' => $cash['opening_amount'], 'posted_balance' => $prefix['balance'],
            'last_sequence' => '1', 'opening_event_id' => $cash['opening_event_id'], 'opened_by' => $cash['opened_by'],
            'opened_at' => (new DateTimeImmutable($cash['opened_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** @param array<string,mixed> $shift
     * @param array<string,mixed> $cash
     * @param array{balance:string,version:int,sequence:string} $prefix
     * @return array<string,mixed> */
    public function publicResult(array $shift, array $cash, array $prefix): array
    {
        return ['document_id' => $shift['id'], 'business_period_id' => $shift['business_period_id'], 'site_id' => $shift['site_id'],
            'status' => 'OPEN', 'operating_mode' => 'STOCK_AND_CASH', 'version' => 1, 'cash_session' => $this->cashResult($cash, $prefix)];
    }

    /** @param array<string,mixed> $claim
     * @param array<string,mixed> $shift
     * @param array<string,mixed> $cash
     * @param array{balance:string,version:int,sequence:string} $prefix
     * @param list<string> $inputSourceIds
     * @return array<string,mixed> */
    public function verifyCommitted(array $claim, array $shift, array $cash, array $prefix, array $inputSourceIds): array
    {
        $this->check($claim['operation'] === 'shifts.open' && $claim['site_id'] === $cash['site_id']
            && $claim['actor_user_id'] === $cash['opened_by'] && $claim['result_reference'] === $shift['id'] && $claim['posted_at'] !== null
            && $shift['id'] === $cash['shift_id'] && $shift['site_id'] === $cash['site_id']
            && $shift['business_period_id'] === $cash['business_period_id'] && $shift['responsible_user_id'] === $cash['responsible_user_id']
            && $shift['opened_by'] === $cash['opened_by'] && $shift['operating_mode'] === 'STOCK_AND_CASH'
            && $cash['expected_operating_mode'] === 'STOCK_AND_CASH');
        $payload = $this->publicPayload($shift, $cash, $inputSourceIds);
        $public = $this->publicResult($shift, $cash, $prefix);
        $flat = [...$this->cashResult($cash, $prefix), 'document_id' => $shift['id']];
        $legacy = ['period_id' => $cash['business_period_id'], 'opening' => $payload['opening']];
        $matchesPublic = $this->matches($claim, $cash['site_id'], $payload, $public);
        $matchesLegacy = $this->matches($claim, $cash['site_id'], $legacy, $flat);
        $this->check($matchesPublic !== $matchesLegacy);

        return $matchesPublic ? $public : $flat;
    }

    /** @param array<string,mixed> $claim
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $result */
    private function matches(array $claim, string $siteId, array $payload, array $result): bool
    {
        return is_array($claim['result_payload']) && $claim['payload_hash'] === $this->canonical->hash(['site_id' => $siteId, 'payload' => $payload])
            && $this->canonical->hash($claim['result_payload']) === $this->canonical->hash($result);
    }

    private function check(bool $condition): void
    {
        if (! $condition) {
            throw new DomainError('CASH_OPENING_CLAIM_PROOF', 'Kết quả mở ca không khớp nguồn quỹ ban đầu.', 409);
        }
    }
}

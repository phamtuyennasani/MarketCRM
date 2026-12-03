<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Support\Commands\CanonicalPayload;

/** Internal context; contains cash aggregates and must never be serialized to a public DTO. */
final readonly class CorrectionContext
{
    /** @param array<string,CustomerSiteAccount> $accounts
     * @param  list<array<string,mixed>>  $returnDecisions
     */
    public function __construct(
        public Site $site,
        public Shift $shift,
        public CashSession $cash,
        public PaymentReceipt $receipt,
        public EffectiveReceiptSnapshot $source,
        public array $accounts,
        public string $activationEpochId,
        public string $originalCashState,
        public ?CashReservationSnapshot $reservations = null,
        public array $returnDecisions = [],
    ) {}

    /** @return array<string,mixed> */
    public function manifest(User $actor, CorrectionRequestData $request): array
    {
        return ['schema' => 1, 'actor_id' => $actor->id, 'site_id' => $this->site->id,
            'activation_epoch_id' => $this->activationEpochId, 'source_fingerprint' => $this->source->fingerprint,
            'source_progression_fingerprint' => $this->source->progressionFingerprint,
            'cash_reservations_fingerprint' => $this->reservations?->fingerprint,
            'return_decisions' => $this->returnDecisions,
            'request_hash' => (new CanonicalPayload)->hash($request->payload()), 'original_cash_state' => $this->originalCashState,
            'shift' => ['id' => $this->shift->id, 'period_id' => $this->shift->business_period_id,
                'status' => $this->shift->status, 'mode' => $this->shift->operating_mode, 'version' => $this->shift->version],
            'cash' => ['id' => $this->cash->id, 'site_id' => $this->cash->site_id, 'shift_id' => $this->cash->shift_id,
                'period_id' => $this->cash->business_period_id, 'state' => $this->cash->state,
                'posted_balance' => $this->cash->posted_balance, 'version' => $this->cash->version, 'sequence' => $this->cash->last_sequence],
            'accounts' => array_values(array_map(static fn (CustomerSiteAccount $a): array => [
                'id' => $a->id, 'site_id' => $a->site_id, 'customer_id' => $a->customer_id,
                'status' => $a->initialization_status, 'balance' => $a->balance, 'version' => $a->version, 'sequence' => $a->last_sequence,
            ], $this->accounts))];
    }
}

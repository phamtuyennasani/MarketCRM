<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;

/** Private current-state context; public previews use an explicit field allowlist. */
final readonly class RefundContext
{
    /** @param array<string,CustomerSiteAccount> $accounts
     * @param  array<string,mixed>  $evidence
     */
    public function __construct(public Site $site, public Shift $shift, public CashSession $cash,
        public string $activationEpochId,
        public ReturnRegistrationFacts|ReturnResolutionSnapshot|RefundObligationSnapshot $source,
        public array $accounts, public ?CashReservationSnapshot $reservations = null, public array $evidence = []) {}

    /** @return array<string,mixed> */
    public function manifest(): array
    {
        return ['schema' => 1, 'site_id' => $this->site->id, 'activation_epoch_id' => $this->activationEpochId,
            'source_fingerprint' => $this->source->fingerprint, 'source_locks' => $this->source->lockIds,
            'shift' => ['id' => $this->shift->id, 'period_id' => $this->shift->business_period_id,
                'mode' => $this->shift->operating_mode, 'status' => $this->shift->status, 'version' => $this->shift->version],
            'cash' => ['id' => $this->cash->id, 'state' => $this->cash->state, 'balance' => $this->cash->posted_balance,
                'version' => $this->cash->version, 'sequence' => $this->cash->last_sequence],
            'reservations' => $this->reservations?->fingerprint,
            'evidence' => $this->evidence,
            'accounts' => array_values(array_map(static fn (CustomerSiteAccount $account): array => [
                'id' => $account->id, 'customer_id' => $account->customer_id, 'site_id' => $account->site_id,
                'status' => $account->initialization_status, 'balance' => $account->balance,
                'version' => $account->version, 'sequence' => $account->last_sequence,
            ], $this->accounts))];
    }
}

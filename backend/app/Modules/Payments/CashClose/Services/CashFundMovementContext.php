<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashSession;
use App\Models\Shift;
use App\Modules\Payments\CashClose\Data\CashFundMovementSnapshot;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;

final readonly class CashFundMovementContext
{
    public function __construct(public Shift $shift, public CashSession $cash, public string $epoch,
        public CashReservationSnapshot $reservations, public ?CashFundMovementSnapshot $source) {}

    /** @return array<string,mixed> */
    public function manifest(): array
    {
        return ['schema' => 1, 'site_id' => $this->cash->site_id, 'activation_epoch_id' => $this->epoch,
            'shift' => ['id' => $this->shift->id, 'status' => $this->shift->status, 'version' => $this->shift->version,
                'period_id' => $this->shift->business_period_id],
            'cash' => ['id' => $this->cash->id, 'state' => $this->cash->state, 'balance' => $this->cash->posted_balance,
                'version' => $this->cash->version, 'sequence' => $this->cash->last_sequence],
            'reservations' => $this->reservations->fingerprint, 'source' => $this->source?->fingerprint];
    }
}

<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $compensation_id
 * @property string $endpoint
 * @property string $site_id
 * @property int $plan_version
 * @property int $sequence
 * @property string $basis_fingerprint
 * @property string $confirmed_by
 * @property CarbonImmutable $confirmed_at
 * @property string $proof_note
 * @property string|null $source_site_id
 * @property string|null $destination_site_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TransferCompensationConfirmation extends CrmModel
{
    protected $table = 'transfer_compensation_confirmations';

    protected function casts(): array
    {
        return ['plan_version' => 'integer', 'sequence' => 'integer', 'confirmed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<TransferCompensation, $this> */
    public function compensation(): BelongsTo
    {
        return $this->belongsTo(TransferCompensation::class, 'compensation_id');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}

<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $site_id
 * @property bool $enabled
 * @property string|null $cutover_batch_id
 * @property string|null $activation_epoch_id
 * @property int $version
 * @property string|null $activated_by
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SitePaymentSetting extends FinancialRecord
{
    protected $table = 'site_payment_settings';

    protected $primaryKey = 'site_id';

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'version' => 'integer',
            'activated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** @return BelongsTo<ReceivableCutoverBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReceivableCutoverBatch::class, 'cutover_batch_id');
    }
}

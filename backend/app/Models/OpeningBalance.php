<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\OpeningBalanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $code
 * @property string $site_id
 * @property CarbonImmutable $opening_at
 * @property string $status
 * @property string $total_qty
 * @property string|null $counted_total_qty
 * @property bool $count_confirmed
 * @property array<int, array<string, mixed>>|null $draft_lines
 * @property string|null $notes
 * @property string $created_by
 * @property string|null $posted_by
 * @property CarbonImmutable|null $posted_at
 * @property int $version
 */
class OpeningBalance extends CrmModel
{
    /** @use HasFactory<OpeningBalanceFactory> */
    use HasFactory;

    protected $hidden = ['posted_site_id'];

    protected function casts(): array
    {
        return ['opening_at' => 'immutable_datetime', 'posted_at' => 'immutable_datetime', 'total_qty' => 'decimal:3', 'counted_total_qty' => 'decimal:3', 'count_confirmed' => 'boolean', 'draft_lines' => 'array', 'version' => 'integer'];
    }

    /** @return HasMany<OpeningBalanceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OpeningBalanceLine::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}

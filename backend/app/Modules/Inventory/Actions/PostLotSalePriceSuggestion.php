<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\Lot;
use App\Models\LotSalePriceSuggestion;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\UnitPrice;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

/**
 * Updates the versioned suggested selling price for a specific lot at a site.
 * Only suggests prices for future sales; never modifies posted sales or revenue.
 */
final class PostLotSalePriceSuggestion
{
    public const string OPERATION = 'inventory.lot-sale-price.post';

    public function __construct(
        private CommandRunner $commands,
        private Access $access,
        private AuditWriter $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $lotId, string $requestKey, array $input): array
    {
        Validator::make(['lot_id' => $lotId], ['lot_id' => ['required', 'uuid']])->validate();
        $data = $this->validate($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        return $this->commands->run($context, ['lot_id' => $lotId, ...$data], function () use ($actor, $lotId, $data, $context): array {
            $this->authorizeWrite($actor, $data['site_id']);
            $lot = Lot::query()->whereKey($lotId)->lockForUpdate()->firstOrFail();
            if (! $this->lotBelongsToSite($lot->id, $data['site_id'])) {
                throw new AuthorizationException('Lô không có lịch sử hoặc tồn kho tại sạp này.');
            }
            $latest = LotSalePriceSuggestion::query()
                ->where('lot_id', $lot->id)
                ->where('site_id', $data['site_id'])
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();
            $currentVersion = $latest !== null ? $latest->version : 0;
            if ($data['expected_version'] !== null && $currentVersion !== $data['expected_version']) {
                throw new DomainError('LOT_SALE_PRICE_VERSION_CONFLICT', 'Giá bán dự kiến của lô đã thay đổi. Hãy đọc lại trước khi lưu.', 409, [
                    'current_version' => $currentVersion,
                ]);
            }
            $now = $this->clock->now();
            $before = $latest?->only(['id', 'suggested_price', 'version', 'changed_by', 'reason']) ?? [];
            $record = LotSalePriceSuggestion::query()->create([
                'lot_id' => $lot->id,
                'site_id' => $data['site_id'],
                'suggested_price' => $data['suggested_price'],
                'version' => $currentVersion + 1,
                'effective_at' => $now,
                'changed_by' => $actor->id,
                'reason' => $data['reason'],
            ]);
            $result = [
                'document_id' => $record->id,
                'type' => 'LOT_SALE_PRICE_SUGGESTION',
                'lot_id' => $lot->id,
                'site_id' => $data['site_id'],
                'version' => $record->version,
                'suggested_price' => $record->suggested_price,
                'reason' => $record->reason,
                'changed_by' => $actor->id,
                'effective_at' => $record->effective_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ];
            $this->audit->record($context, self::OPERATION, $before, $result, $record->id);

            return $result;
        }, fn (array $result) => $this->authorizeRead($actor, $result['site_id']));
    }

    private function authorizeWrite(User $actor, string $siteId): void
    {
        if ($this->access->allows($actor, 'costs.manage', $siteId) || $this->access->allows($actor, 'purchase-plans.manage', $siteId)) {
            return;
        }
        throw new AuthorizationException('Bạn không có quyền cập nhật giá bán dự kiến cho lô tại sạp này.');
    }

    private function authorizeRead(User $actor, string $siteId): void
    {
        foreach (['costs.view', 'costs.manage', 'purchase-plans.view', 'purchase-plans.manage', 'stock.view'] as $perm) {
            if ($this->access->allows($actor, $perm, $siteId)) {
                return;
            }
        }
        throw new AuthorizationException('Bạn không có quyền xem giá bán dự kiến tại sạp này.');
    }

    private function lotBelongsToSite(string $lotId, string $siteId): bool
    {
        return DB::table('stock_movements')
            ->where('location_type', 'SITE')->where('site_id', $siteId)->where('lot_id', $lotId)->exists()
            || DB::table('stock_balances as b')
                ->join('stock_locations as l', 'l.id', '=', 'b.location_id')
                ->where('l.type', 'SITE')->where('l.site_id', $siteId)->where('b.lot_id', $lotId)->exists();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{site_id: string, suggested_price: string, reason: string, expected_version: int|null}
     */
    private function validate(array $input): array
    {
        $allowed = ['site_id', 'suggested_price', 'reason', 'expected_version'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }
        $values = Validator::make($input, [
            'site_id' => ['required', 'uuid', 'exists:sites,id'],
            'suggested_price' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'expected_version' => ['nullable', 'integer', 'min:0'],
        ])->validate();
        try {
            $price = UnitPrice::of($values['suggested_price']);
            if ($price->isNegative()) {
                throw new InvalidArgumentException;
            }
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages(['suggested_price' => 'Giá bán dự kiến phải là chuỗi decimal không âm, tối đa 4 số lẻ.']);
        }
        $reason = trim($values['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Lý do cập nhật giá bán dự kiến là bắt buộc.']);
        }

        return [
            'site_id' => $values['site_id'],
            'suggested_price' => $price->toString(),
            'reason' => $reason,
            'expected_version' => isset($values['expected_version']) ? (int) $values['expected_version'] : null,
        ];
    }
}

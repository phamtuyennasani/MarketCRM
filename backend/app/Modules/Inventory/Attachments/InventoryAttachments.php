<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Attachments;

use App\Models\Attachment;
use App\Models\CrmModel;
use App\Models\Site;
use App\Models\StockConditionChange;
use App\Models\StockCount;
use App\Models\User;
use App\Models\WasteDocument;
use App\Modules\Identity\Access;
use App\Modules\Inventory\StockCountAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

final class InventoryAttachments
{
    public const string WASTE_IMAGE = 'WASTE_IMAGE';

    public const string STOCK_COUNT_IMAGE = 'STOCK_COUNT_IMAGE';

    public const string STOCK_CONDITION_IMAGE = 'STOCK_CONDITION_IMAGE';

    /** @var array<string, array{segment: string, operation: string, source_type: string, model: class-string<CrmModel>, permissions: list<string>}> */
    private const array TYPES = [
        self::WASTE_IMAGE => ['segment' => 'waste-images', 'operation' => 'inventory.waste-image.store', 'source_type' => 'WASTE_DOCUMENT', 'model' => WasteDocument::class, 'permissions' => ['wastage.create']],
        self::STOCK_COUNT_IMAGE => ['segment' => 'stock-count-images', 'operation' => 'inventory.stock-count-image.store', 'source_type' => 'STOCK_COUNT', 'model' => StockCount::class, 'permissions' => ['inventory.count']],
        self::STOCK_CONDITION_IMAGE => ['segment' => 'stock-condition-images', 'operation' => 'inventory.stock-condition-image.store', 'source_type' => 'STOCK_CONDITION_CHANGE', 'model' => StockConditionChange::class, 'permissions' => ['hold.create', 'hold.release']],
    ];

    public function __construct(private Access $access, private StockCountAccess $reads) {}

    /** @return array{segment: string, operation: string, source_type: string, model: class-string<CrmModel>, permissions: list<string>} */
    public static function type(string $purpose): array
    {
        return self::TYPES[$purpose] ?? throw new InvalidArgumentException('Unsupported inventory attachment purpose.');
    }

    public function create(User $user, string $siteId, string $purpose): bool
    {
        $type = self::type($purpose);
        if (! Site::query()->whereKey($siteId)->where('is_active', true)->exists()
            || ! $this->access->allows($user, 'stock.view', $siteId)
            || ! $this->access->allows($user, 'shifts.view', $siteId)) {
            return false;
        }
        foreach ($type['permissions'] as $permission) {
            if ($this->access->allows($user, $permission, $siteId)) {
                return true;
            }
        }

        return false;
    }

    public function view(User $user, Attachment $attachment, string $purpose): bool
    {
        $type = self::type($purpose);
        $current = Attachment::query()->find($attachment->id);
        if (! $current || $current->purpose !== $purpose || $current->site_id === null) {
            return false;
        }
        if ($current->bound_source_type === null && $current->bound_source_id === null) {
            return $current->owner_user_id === $user->id && $this->create($user, $current->site_id, $purpose);
        }
        if ($current->bound_source_type !== $type['source_type'] || ! is_string($current->bound_source_id)) {
            return false;
        }
        $source = $type['model']::query()->find($current->bound_source_id);
        if (! $source || $source->getAttribute('site_id') !== $current->site_id
            || ! in_array($current->id, $source->getAttribute('attachment_ids') ?? [], true)) {
            return false;
        }
        try {
            $this->reads->site($user, $current->site_id);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }

    /**
     * Bind once to an actual document while participating in its transaction.
     * Existing bindings to the same document can be retained by another editor;
     * only newly bound images must belong to the current actor.
     *
     * @param  list<string>  $ids
     */
    public function claim(User $actor, string $siteId, string $purpose, array $ids, string $sourceType, string $sourceId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Inventory attachments must be claimed in the document transaction.');
        }
        $type = self::type($purpose);
        if ($sourceType !== $type['source_type']) {
            throw new InvalidArgumentException('Inventory attachment purpose does not match its source.');
        }
        Validator::make(['attachment_ids' => $ids, 'source_id' => $sourceId], [
            'attachment_ids' => ['present', 'array', 'list', 'max:10'],
            'attachment_ids.*' => ['required', 'uuid', 'distinct:strict'], 'source_id' => ['required', 'uuid'],
        ])->validate();
        if (! $this->create($actor, $siteId, $purpose)) {
            throw new AuthorizationException('Bạn không có quyền đính kèm ảnh tại điểm này.');
        }
        if (! $type['model']::query()->whereKey($sourceId)->where('site_id', $siteId)->exists()) {
            throw ValidationException::withMessages(['attachment_ids' => 'Chứng từ ảnh không tồn tại tại điểm này.']);
        }
        $attachments = Attachment::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($ids as $index => $id) {
            $attachment = $attachments->get($id);
            $sameSource = $attachment && $attachment->bound_source_type === $sourceType && $attachment->bound_source_id === $sourceId;
            if (! $attachment || $attachment->site_id !== $siteId || $attachment->purpose !== $purpose
                || (! $sameSource && ($attachment->owner_user_id !== $actor->id || $attachment->bound_source_type !== null || $attachment->bound_source_id !== null))) {
                throw ValidationException::withMessages(['attachment_ids.'.$index => 'Ảnh phải đúng mục đích, cùng điểm, do bạn tải và chưa gắn chứng từ khác.']);
            }
            if (! $sameSource) {
                $attachment->forceFill(['bound_source_type' => $sourceType, 'bound_source_id' => $sourceId])->save();
            }
        }
    }
}

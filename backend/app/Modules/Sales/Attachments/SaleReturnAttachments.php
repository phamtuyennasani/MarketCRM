<?php

declare(strict_types=1);

namespace App\Modules\Sales\Attachments;

use App\Models\Attachment;
use App\Models\SaleReturn;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

final class SaleReturnAttachments
{
    public const string PURPOSE = 'SALE_RETURN_IMAGE';

    public const string SOURCE = 'SALE_RETURN';

    public const string OPERATION = 'sales.sale-return-image.store';

    public const string DIRECTORY = 'sales/sale-return-images';

    public function __construct(private Access $access) {}

    public function create(User $actor, string $siteId): bool
    {
        return Site::query()->whereKey($siteId)->where('is_active', true)->exists()
            && $this->access->allows($actor, 'sales.view', $siteId)
            && $this->access->allows($actor, 'sales.return', $siteId);
    }

    public function view(User $actor, Attachment $attachment): bool
    {
        $current = Attachment::query()->find($attachment->id);
        if (! $current || $current->purpose !== self::PURPOSE || $current->site_id === null) {
            return false;
        }
        if ($current->bound_source_type === null && $current->bound_source_id === null) {
            return $current->owner_user_id === $actor->id && $this->create($actor, $current->site_id);
        }
        if ($current->bound_source_type !== self::SOURCE || $current->bound_source_id === null) {
            return false;
        }
        $return = SaleReturn::query()->find($current->bound_source_id);

        return $return !== null && $return->status === 'POSTED' && $return->site_id === $current->site_id
            && in_array($current->id, $return->attachment_ids, true)
            && $this->access->allows($actor, 'sales.view', $current->site_id);
    }

    /** @param list<string> $ids */
    public function claim(User $actor, string $siteId, array $ids, string $returnId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Sale return images must be claimed in the return transaction.');
        }
        Validator::make(['attachment_ids' => $ids, 'return_id' => $returnId], [
            'attachment_ids' => ['present', 'array', 'list', 'max:10'],
            'attachment_ids.*' => ['required', 'uuid', 'distinct:strict'], 'return_id' => ['required', 'uuid'],
        ])->validate();
        if (! $this->create($actor, $siteId)) {
            throw new AuthorizationException('Bạn không có quyền đính kèm ảnh trả hàng tại điểm này.');
        }
        $return = SaleReturn::query()->whereKey($returnId)->where('site_id', $siteId)->first();
        if (! $return || $return->status !== 'POSTING' || $return->posted_by !== $actor->id || $return->attachment_ids !== $ids) {
            throw ValidationException::withMessages(['attachment_ids' => 'Ảnh phải thuộc đúng phiếu trả đang được nhận tại điểm này.']);
        }
        $attachments = Attachment::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($ids as $index => $id) {
            $attachment = $attachments->get($id);
            $sameSource = $attachment && $attachment->bound_source_type === self::SOURCE && $attachment->bound_source_id === $returnId;
            if (! $attachment || $attachment->site_id !== $siteId || $attachment->purpose !== self::PURPOSE
                || $attachment->owner_user_id !== $actor->id
                || (! $sameSource && ($attachment->bound_source_type !== null || $attachment->bound_source_id !== null))) {
                throw ValidationException::withMessages(['attachment_ids.'.$index => 'Ảnh trả phải cùng điểm, do bạn tải và chưa gắn chứng từ khác.']);
            }
            if (! $sameSource) {
                $attachment->forceFill(['bound_source_type' => self::SOURCE, 'bound_source_id' => $returnId])->save();
            }
        }
    }
}

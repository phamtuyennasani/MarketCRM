<?php

namespace App\Modules\Purchasing;

use App\Models\Attachment;
use App\Models\GoodsReceipt;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Support\Facades\DB;

final class ReceiptAttachmentPolicy
{
    public function __construct(private Access $access) {}

    public function create(User $user, string $siteId): bool
    {
        return Site::query()->whereKey($siteId)->where('is_active', true)->exists()
            && $user->sites()->whereKey($siteId)->exists()
            && $this->access->allows($user, 'goods-receipts.create', $siteId);
    }

    public function view(User $user, Attachment $attachment): bool
    {
        $current = Attachment::query()->find($attachment->id);
        if (! $current || $current->purpose !== 'GOODS_RECEIPT_IMAGE' || $current->site_id === null
            || ! $user->sites()->whereKey($current->site_id)->exists()) {
            return false;
        }
        $link = DB::table('goods_receipt_attachments')->where('attachment_id', $current->id)->first();
        if (! $link) {
            return $current->owner_user_id === $user->id && $this->create($user, $current->site_id);
        }
        $receipt = GoodsReceipt::query()->where('id', $link->goods_receipt_id)->first();

        return $receipt && $receipt->site_id === $current->site_id
            && $this->access->allows($user, 'goods-receipts.view', $receipt->site_id);
    }
}

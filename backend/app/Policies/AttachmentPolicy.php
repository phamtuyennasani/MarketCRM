<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Product;
use App\Models\User;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use Illuminate\Auth\Access\AuthorizationException;

class AttachmentPolicy
{
    public function __construct(private CatalogAccess $access) {}

    public function create(User $user): bool
    {
        return $this->access->canManage($user, CatalogKind::Products);
    }

    public function view(User $user, Attachment $attachment, ?string $siteId = null): bool
    {
        if ($attachment->purpose !== 'PRODUCT_IMAGE' || ($attachment->site_id !== null && $attachment->site_id !== $siteId)) {
            return false;
        }
        if ($this->access->canManage($user, CatalogKind::Products)) {
            return $attachment->owner_user_id === $user->id || Product::query()->where('image_attachment_id', $attachment->id)->exists();
        }
        try {
            $this->access->authorizeView($user, CatalogKind::Products, $siteId);

            return Product::query()->where('image_attachment_id', $attachment->id)->exists();
        } catch (AuthorizationException) {
            return false;
        }
    }
}

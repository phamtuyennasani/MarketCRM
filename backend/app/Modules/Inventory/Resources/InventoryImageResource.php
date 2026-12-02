<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Resources;

use App\Models\Attachment;
use App\Models\User;
use App\Modules\Inventory\Attachments\InventoryAttachments;

final class InventoryImageResource
{
    public function __construct(private InventoryAttachments $policy) {}

    /** @param list<string> $ids
     * @return list<array<string, mixed>>
     */
    public function make(User $actor, array $ids, string $purpose): array
    {
        $segment = InventoryAttachments::type($purpose)['segment'];

        return array_values(Attachment::query()->whereIn('id', $ids)->orderBy('id')->get()->filter(fn (Attachment $attachment): bool => $this->policy->view($actor, $attachment, $purpose))
            ->map(fn (Attachment $attachment): array => ['id' => $attachment->id, 'mime_type' => $attachment->getAttribute('mime_type'),
                'size' => $attachment->getAttribute('size'), 'url' => route('inventory.'.$segment.'.show', ['attachment' => $attachment->id], false)])->values()->all());
    }
}

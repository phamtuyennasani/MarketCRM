<?php

namespace App\Modules\Catalog;

use App\Models\Product;

final class CatalogResource
{
    /** @return array<string, mixed> */
    public static function entry(CatalogKind $kind, CatalogRecord $record, ?string $siteId = null): array
    {
        $result = ['id' => $record->getKey()];
        foreach ($kind->fields() as $field) {
            $result[$field] = $record->getAttribute($field);
        }
        $result['version'] = $record->version;
        $result['created_at'] = $record->created_at?->utc()->format('Y-m-d\TH:i:s.u\Z');
        $result['updated_at'] = $record->updated_at?->utc()->format('Y-m-d\TH:i:s.u\Z');
        if ($record instanceof Product) {
            $result['image_url'] = $record->image_attachment_id === null ? null : route('catalog.attachments.show', array_filter([
                'attachment' => $record->image_attachment_id,
                'site_id' => $siteId,
            ]));
        }

        return $result;
    }
}

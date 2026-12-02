<?php

namespace App\Modules\Catalog;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class CatalogQuery
{
    public function __construct(private CatalogAccess $access) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     */
    public function filters(array $input, ?string $siteId): array
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:200'],
            'active' => ['nullable', Rule::in(['all', '1', '0'])],
            'category' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['WHOLESALE', 'RETAIL', 'WASTE', 'ADJUSTMENT'])],
        ])->validate();

        return ['search' => trim($values['search'] ?? ''), 'active' => $values['active'] ?? 'all',
            'category' => $values['category'] ?? null, 'type' => $values['type'] ?? null, 'site_id' => $siteId];
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return Builder<CatalogRecord>
     */
    public function builder(User $actor, CatalogKind $kind, array $filters): Builder
    {
        $this->access->authorizeView($actor, $kind, $filters['site_id']);
        $query = $kind->model()::query();
        if ($filters['active'] !== 'all') {
            $query->where('is_active', $filters['active'] === '1');
        }
        if ($kind === CatalogKind::Products && $filters['category'] !== null) {
            $query->where('category', $filters['category']);
        }
        if (in_array($kind, [CatalogKind::Customers, CatalogKind::Reasons], true) && $filters['type'] !== null) {
            $query->where('type', $filters['type']);
        }
        if ($filters['search'] !== '') {
            $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $filters['search']).'%';
            $rawSearch = $filters['search'];
            $query->where(function (Builder $query) use ($kind, $search, $rawSearch): void {
                $query->whereRaw("CONVERT(code USING utf8mb4) LIKE ? ESCAPE '='", [$search])->orWhereRaw("name LIKE ? ESCAPE '='", [$search]);
                if (in_array($kind, [CatalogKind::Suppliers, CatalogKind::Customers], true)) {
                    $query->orWhereRaw("phone LIKE ? ESCAPE '='", [$search]);
                }
                if ($kind === CatalogKind::Customers) {
                    $normalized = PhoneNumber::normalize($rawSearch);
                    if ($normalized !== null) {
                        $query->orWhere('phone_normalized', 'like', '%'.$normalized.'%');
                    }
                }
            });
        }

        return $query->orderBy('code')->orderBy('id');
    }
}

<?php

namespace App\Support\Http;

use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;

final class FormSiteSelection
{
    /** @param list<string> $permissions
     * @return Collection<int, Site>
     */
    public static function sites(User $actor, array $permissions): Collection
    {
        return app(Access::class)->siteAccess($actor)->sitesWith($permissions);
    }

    /** @param \Illuminate\Support\Collection<int, Site> $sites */
    public static function resolve(\Illuminate\Support\Collection $sites, ?string $siteId = null): string
    {
        $input = $siteId ?? request()->query('site_id');
        $validator = Validator::make(['site_id' => $input], ['site_id' => ['nullable', 'uuid']]);
        abort_if($validator->fails(), 422, 'Mã sạp không hợp lệ.');
        $selected = strtolower($validator->validated()['site_id'] ?? '');
        if ($selected !== '') {
            abort_unless($sites->contains('id', $selected), 403, 'Bạn không có quyền thực hiện thao tác tại sạp này.');

            return $selected;
        }

        return $sites->count() === 1 ? $sites->first()->id : '';
    }
}

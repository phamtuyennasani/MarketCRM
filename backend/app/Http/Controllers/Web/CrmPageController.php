<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Models\Permission;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Support\Crm\Screens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CrmPageController extends Controller
{
    public function show(Request $request, string $screen, OfficeSiteScope $scope, Screens $screens, Access $access, ?string $record = null): Response
    {
        $actor = $scope->actor($request);
        abort_unless(in_array($screen, $screens->navigation($actor, $access), true), 403);
        if ($record === 'create') {
            abort_unless(isset(Screens::CREATE[$screen]) && $access->allows($actor, Screens::CREATE[$screen]), 403);
        }
        $query = $request->validate(['site_id' => ['nullable', 'uuid'], 'page' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:200'], 'active' => ['nullable', 'in:all,1,0']]);

        return Inertia::render('Crm/Resource', [
            'user' => $actor->only(['name', 'username', 'email']),
            'canViewStock' => $access->siteAccess($actor, activeOnly: false)->sitesWith(['stock.view'])->isNotEmpty(),
            'screen' => $screen, 'recordId' => $record, 'query' => $query,
        ]);
    }

    public function capabilities(Request $request, OfficeSiteScope $scope, Access $access): JsonResponse
    {
        $values = $request->validate(['site_id' => ['nullable', 'uuid']]);
        $actor = $scope->actor($request);
        $grants = $access->siteAccess($actor, activeOnly: false);
        $all = $grants->permissions();
        $permissions = $all['global'];
        if (isset($values['site_id']) && $grants->sites->contains('id', $values['site_id'])) {
            $permissions = array_values(array_unique([...$permissions, ...($all['sites'][$values['site_id']] ?? [])]));
        }

        return response()->json(['data' => $permissions])->header('Cache-Control', 'private, no-store');
    }

    public function sites(Request $request, OfficeSiteScope $scope, Access $access): JsonResponse
    {
        $values = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $ids = $access->sites($scope->actor($request), false)->modelKeys();
        $query = Site::query()->whereIn('id', $ids);
        if (($values['search'] ?? '') !== '') {
            $like = '%'.addcslashes($values['search'], '\\%_').'%';
            $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }
        $rows = $query->orderBy('code')->paginate(20, ['id', 'code', 'name']);

        return response()->json(['data' => $rows->items(), 'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]])->header('Cache-Control', 'private, no-store');
    }

    public function permissions(Request $request, OfficeSiteScope $scope, Access $access): JsonResponse
    {
        $access->authorize($scope->actor($request), 'identity.manage');
        $values = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = Permission::query();
        if (($values['search'] ?? '') !== '') {
            $like = '%'.addcslashes($values['search'], '\\%_').'%';
            $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }
        $rows = $query->orderBy('code')->paginate(20, ['id', 'code', 'name']);

        return response()->json(['data' => $rows->items(), 'pagination' => ['page' => $rows->currentPage(), 'last_page' => $rows->lastPage()]])->header('Cache-Control', 'private, no-store');
    }
}

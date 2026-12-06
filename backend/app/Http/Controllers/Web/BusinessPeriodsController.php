<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\BusinessPeriodsAccess;
use App\Support\Crm\BusinessPeriodsFilters;
use App\Support\Crm\BusinessPeriodsReadModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BusinessPeriodsController extends Controller
{
    public function __construct(private OfficeSiteScope $scope, private BusinessPeriodsAccess $access,
        private BusinessPeriodsFilters $filters, private BusinessPeriodsReadModel $periods) {}

    public function show(Request $request): Response
    {
        $actor = $this->scope->actor($request);
        $filters = $this->filters->parse($request->query());

        return Inertia::render('Crm/BusinessPeriods', ['user' => $actor->only(['id', 'name', 'username', 'email']),
            'initialFilters' => $filters, ...$this->access->pagePermissions($actor)]);
    }

    public function data(Request $request): JsonResponse
    {
        return response()->json($this->periods->read($this->scope->actor($request), $this->filters->parse($request->query())))
            ->header('Cache-Control', 'private, no-store');
    }
}

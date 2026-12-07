<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\CustomerProfileAccess;
use App\Support\Crm\CustomerProfileFilters;
use App\Support\Crm\CustomerProfileReadModel;
use App\Support\Crm\CustomerProfileSaveIntent;
use App\Support\Crm\CustomerProfileSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CustomerProfileController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private CustomerProfileAccess $access,
        private CustomerProfileFilters $filters, private CustomerProfileReadModel $customers) {}

    public function show(Request $request, string $record): Response
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);
        if ($record === 'create') {
            $this->access->authorizeWrite($actor);
        }
        $input = [...$request->query(), 'customer_id' => $record === 'create' ? null : $record];
        $filters = $this->filters->parse($input);
        $scope = $this->access->scope($actor, $filters['site_id']);
        $navigation = $this->access->pagePermissions($actor, $filters['site_id']);
        $this->access->assertCurrent($actor, $scope);

        return Inertia::render('Crm/CustomerProfile', ['user' => $actor->only(['id', 'name', 'username']),
            'initialFilters' => $filters, 'isCreate' => $record === 'create', ...$navigation]);
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorize($actor);

        return $this->json($this->customers->read($actor, $this->filters->parse($request->query())));
    }

    public function prepare(Request $request, CustomerProfileSaveIntent $intent): JsonResponse
    {
        return $this->json($intent->prepare($this->office->actor($request), $request->json()->all()));
    }

    public function recover(Request $request, CustomerProfileSaveResultLookup $lookup): JsonResponse
    {
        $result = $lookup->read($this->office->actor($request), $request->query());

        return $this->json($result['body'], $result['status']);
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}

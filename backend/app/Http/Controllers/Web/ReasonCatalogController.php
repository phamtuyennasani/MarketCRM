<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\V1\OfficeSiteScope;
use App\Support\Crm\ReasonCatalogAccess;
use App\Support\Crm\ReasonCatalogFilters;
use App\Support\Crm\ReasonCatalogReadModel;
use App\Support\Crm\ReasonCatalogSaveIntent;
use App\Support\Crm\ReasonCatalogSaveResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ReasonCatalogController extends Controller
{
    public function __construct(private OfficeSiteScope $office, private ReasonCatalogAccess $access,
        private ReasonCatalogFilters $filters, private ReasonCatalogReadModel $reasons) {}

    public function show(Request $request): Response
    {
        return $this->page($request, null, false);
    }

    public function record(Request $request, string $record): Response
    {
        abort_unless($record === 'create' || Str::isUuid($record), 404);

        return $this->page($request, $record === 'create' ? null : strtolower($record), $record === 'create');
    }

    public function data(Request $request): JsonResponse
    {
        $actor = $this->office->actor($request);
        $scope = $this->access->scope($actor);
        try {
            return $this->json($this->reasons->read($actor, $this->filters->parse($request->query())));
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }

    public function savePrepare(Request $request, ReasonCatalogSaveIntent $intent): JsonResponse
    {
        $actor = $this->office->actor($request);
        $this->access->authorizeWrite($actor);
        try {
            foreach (array_keys($request->query()) as $field) {
                throw ValidationException::withMessages([(string) $field => 'Lưu danh mục chung không nhận bộ lọc hoặc phạm vi sạp.']);
            }

            return $this->json($intent->prepare($actor, $request->json()->all()));
        } finally {
            $this->access->authorizeWrite($actor);
        }
    }

    public function saveRecover(Request $request, ReasonCatalogSaveResultLookup $lookup): JsonResponse
    {
        $result = $lookup->read($this->office->actor($request), $request->query());

        return $this->json($result['body'], $result['status']);
    }

    private function page(Request $request, ?string $id, bool $create): Response
    {
        $actor = $this->office->actor($request);
        $scope = $this->access->scope($actor);
        try {
            if ($create) {
                $this->access->authorizeWrite($actor);
            }
            $filters = $this->filters->parse($request->query());
            if ($id !== null || $create) {
                $filters['reason_id'] = $id;
            }
            if ($filters['reason_id'] !== null) {
                $this->reasons->read($actor, $filters);
            }
            $navigation = $this->access->pagePermissions($actor);

            return Inertia::render('Crm/ReasonCatalog', ['user' => $actor->only(['id', 'name', 'username']),
                'initialFilters' => $filters, 'isCreate' => $create, ...$navigation]);
        } finally {
            $this->access->assertCurrent($actor, $scope);
        }
    }

    /** @param array<string,mixed> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}

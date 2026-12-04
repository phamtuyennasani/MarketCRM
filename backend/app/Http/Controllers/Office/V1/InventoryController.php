<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Models\OpeningBalance;
use App\Modules\Inventory\Actions\PostAdminStockAdjustment;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostLotSalePriceSuggestion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\AdminStockAdjustmentQuery;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Modules\Inventory\Queries\LotCostQuery;
use App\Modules\Inventory\Queries\LotSalePriceQuery;
use App\Modules\Inventory\Queries\OpeningQuery;
use App\Modules\Inventory\Queries\StockDocumentQuery;
use App\Support\Commands\CommandContext;
use App\Support\Http\ApiResponse;
use App\Support\Http\IdempotencyKey;
use App\Support\Http\PageParameters;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

final class InventoryController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private InventoryQuery $inventory,
        private InventoryFilters $filters,
        private OpeningQuery $openings,
        private LotCostQuery $lotCosts,
        private LotSalePriceQuery $salePrices,
        private AdminStockAdjustmentQuery $adjustments,
        private StockDocumentQuery $documents,
    ) {}

    public function products(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $values = $this->filters->stock($request->query(), false, false, true);
        $siteIds = $this->scope->resolveSites($actor, ['stock.view'], $values['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->inventory->productBalancesForSites($actor, $siteIds, $values, $page);

        $response = ApiResponse::paginated(
            $result['data'],
            $result['total'],
            $page,
            [...$values, 'site_ids' => $siteIds],
            isset($values['as_of']) ? new DateTimeImmutable($values['as_of']) : null,
        );
        $payload = $response->getData(true);
        $payload['summary'] = $result['summary'];

        return response()->json($payload);
    }

    public function balances(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $values = $this->filters->stock($request->query(), false, false, true);
        $siteIds = $this->scope->resolveSites($actor, ['stock.view'], $values['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->inventory->balancesForSites($actor, $siteIds, $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$values, 'site_ids' => $siteIds], isset($values['as_of']) ? new DateTimeImmutable($values['as_of']) : null);
    }

    public function movements(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $values = $this->filters->stock($request->query(), false, true, true);
        $siteIds = $this->scope->resolveSites($actor, ['stock.view'], $values['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->inventory->movementsForSites($actor, $siteIds, $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$values, 'site_ids' => $siteIds], isset($values['as_of']) ? new DateTimeImmutable($values['as_of']) : null);
    }

    public function market(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $values = $this->filters->stock($request->query(), true, false);
        $page = PageParameters::fromRequest($request);
        $result = $this->inventory->market($actor, $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $values, isset($values['as_of']) ? new DateTimeImmutable($values['as_of']) : null);
    }

    public function lot(Request $request, string $lot): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $this->inventory->lot($this->scope->actor($request), $lot, $siteId)]);
    }

    public function openings(Request $request): JsonResponse
    {
        $values = $this->filters->openings($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $this->openings->listing($this->scope->actor($request), $values, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $values);
    }

    public function opening(Request $request, string $opening): JsonResponse
    {
        return response()->json(['data' => $this->openings->show($this->scope->actor($request), $opening)]);
    }

    public function storeOpening(Request $request, SaveOpeningBalance $save): JsonResponse
    {
        return $this->saveOpening($request, $save);
    }

    public function updateOpening(Request $request, string $opening, SaveOpeningBalance $save): JsonResponse
    {
        return $this->saveOpening($request, $save, $opening);
    }

    public function postOpening(Request $request, string $opening, PostOpeningBalance $post): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->scope->body($request);
        if (array_key_exists('opening_balance_id', $data)) {
            throw ValidationException::withMessages(['opening_balance_id' => 'Mã chứng từ lấy từ đường dẫn.']);
        }
        $result = $post->handle($actor, $key, [...$data, 'opening_balance_id' => $opening]);

        return ApiResponse::command(new CommandContext($actor->id, 'inventory.opening.post', $key, OpeningBalance::query()->whereKey($result['document_id'])->firstOrFail()->site_id), $result);
    }

    public function lotCosts(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->lotCosts->filters($request->query(), false);
        $siteIds = $this->scope->resolveSites($actor, ['costs.view'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $rows = $this->lotCosts->listing($actor, $filters, $page, $siteIds);

        return ApiResponse::paginated($rows['data'], $rows['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }

    public function lotCost(Request $request, string $lot): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $this->lotCosts->show($this->scope->actor($request), $lot, $siteId)]);
    }

    public function storeLotCost(Request $request, string $lot, PostLotCostVersion $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $lot, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, PostLotCostVersion::OPERATION, $key, $result['site_id']), $result);
    }

    public function bulkLotCosts(Request $request, PostLotCostVersion $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $body = $this->scope->body($request, false);
        foreach (array_keys($body) as $field) {
            if (! in_array($field, ['site_id', 'rows'], true)) {
                throw ValidationException::withMessages([$field => 'Trường nhập giá nhiều lô không được hỗ trợ.']);
            }
        }
        $input = $request->validate([
            'site_id' => ['required', 'uuid'],
            'rows' => ['required', 'array', 'min:1', 'max:50'],
            'rows.*' => ['required', 'array:lot_id,version,unit_cost,reason,request_key'],
            'rows.*.lot_id' => ['required', 'uuid', 'distinct'],
            'rows.*.request_key' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,128}\z/D', 'distinct'],
        ]);
        $results = [];
        foreach ($input['rows'] as $index => $row) {
            $lot = $row['lot_id'];
            $key = $row['request_key'];
            unset($row['lot_id'], $row['request_key']);
            try {
                $result = $action->handle($actor, $lot, $key, ['site_id' => $input['site_id'], ...$row]);
                $results[] = ['index' => $index, 'lot_id' => $lot, 'request_key' => $key, 'status' => 200, 'result' => $result];
            } catch (Throwable $exception) {
                $response = ApiResponse::exception($exception, $request);
                if ($response->status() >= 500) {
                    report($exception);
                }
                $results[] = ['index' => $index, 'lot_id' => $lot, 'request_key' => $key, 'status' => $response->status(), 'error' => $response->getData(true)];
            }
        }

        return response()->json(['data' => $results]);
    }

    public function lotSalePrices(Request $request, string $lot): JsonResponse
    {
        $siteId = $request->validate(['site_id' => ['required', 'uuid']])['site_id'];

        return response()->json(['data' => $this->salePrices->history($this->scope->actor($request), $lot, $siteId)]);
    }

    public function storeLotSalePrice(Request $request, string $lot, PostLotSalePriceSuggestion $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $lot, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, PostLotSalePriceSuggestion::OPERATION, $key, $result['site_id']), $result);
    }

    public function adjustments(Request $request): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $siteId = $request->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? null;
        $siteIds = $this->scope->resolveSites($actor, ['stock.view'], $siteId);
        $page = PageParameters::fromRequest($request);
        $result = $this->adjustments->index($actor, $siteIds, $request->query(), $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$result['filters'], 'site_ids' => $siteIds]);
    }

    public function adjustment(Request $request, string $adjustment): JsonResponse
    {
        return response()->json(['data' => $this->adjustments->show($this->scope->actor($request), $adjustment)]);
    }

    public function storeAdjustment(Request $request, PostAdminStockAdjustment $action): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $result = $action->handle($actor, $key, $this->scope->body($request));

        return ApiResponse::command(new CommandContext($actor->id, PostAdminStockAdjustment::OPERATION, $key, $result['site_id']), $result);
    }

    public function wasteDocuments(Request $request): JsonResponse
    {
        return $this->stockDocuments($request, 'waste');
    }

    public function wasteDocument(Request $request, string $document): JsonResponse
    {
        return response()->json(['data' => $this->documents->show($this->scope->actor($request), 'waste', $document)]);
    }

    public function conditionChanges(Request $request): JsonResponse
    {
        return $this->stockDocuments($request, 'condition');
    }

    public function conditionChange(Request $request, string $document): JsonResponse
    {
        return response()->json(['data' => $this->documents->show($this->scope->actor($request), 'condition', $document)]);
    }

    private function saveOpening(Request $request, SaveOpeningBalance $save, ?string $id = null): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $data = $this->scope->body($request);
        $result = $save->handle($actor, $key, $data, $id);

        return ApiResponse::command(new CommandContext($actor->id, 'inventory.opening.save', $key, $data['site_id']), $result);
    }

    private function stockDocuments(Request $request, string $kind): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $filters = $this->documents->filters($request->query(), true);
        $siteIds = $this->scope->resolveSites($actor, ['stock.view', 'inventory.count', 'inventory.adjust'], $filters['site_id'] ?? null);
        $page = PageParameters::fromRequest($request);
        $result = $this->documents->listingForSites($actor, $kind, $siteIds, $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, [...$filters, 'site_ids' => $siteIds]);
    }
}

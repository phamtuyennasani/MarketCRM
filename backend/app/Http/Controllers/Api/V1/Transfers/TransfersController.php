<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Queries\TransferQuery;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;
use App\Support\Http\ApiResponse;
use App\Support\Http\PageParameters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TransfersController extends Controller
{
    public function index(Request $request, TransferQuery $query): JsonResponse
    {
        $filters = $query->filters($request->query());
        $page = PageParameters::fromRequest($request);
        $result = $query->listing($request->user(), $filters, $page);

        return ApiResponse::paginated($result['data'], $result['total'], $page, $filters);
    }

    public function show(Request $request, string $transfer, TransferQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $transfer)]);
    }

    public function options(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function store(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function update(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function cancel(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function previewDispatch(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function dispatch(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function previewReceipt(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function receive(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function inspection(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function previewWaste(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function waste(): never
    {
        InterSiteTransferDisabled::deny();
    }
}

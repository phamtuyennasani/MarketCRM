<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Queries\TransferCompensationQuery;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TransferCompensationsController extends Controller
{
    public function options(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function show(Request $request, string $transfer, string $compensation, TransferCompensationQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $transfer, $compensation)]);
    }

    public function posting(Request $request, string $transfer, string $compensation, string $posting, TransferCompensationQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->posting($request->user(), $transfer, $compensation, $posting)]);
    }

    public function store(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function confirm(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function preview(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function resolve(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function cancel(): never
    {
        InterSiteTransferDisabled::deny();
    }
}

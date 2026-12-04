<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Http\Controllers\Controller;
use App\Modules\Transfers\Queries\TransferReturnQuery;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TransferReturnsController extends Controller
{
    public function show(Request $request, string $transfer, string $resolution, TransferReturnQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $transfer, $resolution)]);
    }

    public function store(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function receive(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function confirm(): never
    {
        InterSiteTransferDisabled::deny();
    }

    public function close(): never
    {
        InterSiteTransferDisabled::deny();
    }
}

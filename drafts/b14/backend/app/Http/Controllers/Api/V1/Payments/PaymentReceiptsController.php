<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Queries\PaymentReceiptQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PaymentReceiptsController extends Controller
{
    public function index(Request $request, PaymentReceiptQuery $query): JsonResponse
    {
        return response()->json($query->listing($request->user(), $request->query()));
    }

    public function show(Request $request, string $receipt, PaymentReceiptQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->show($request->user(), $receipt)]);
    }
}

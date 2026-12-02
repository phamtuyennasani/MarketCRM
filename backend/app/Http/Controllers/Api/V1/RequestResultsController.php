<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Commands\RequestResultLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RequestResultsController extends Controller
{
    public function show(Request $request, RequestResultLookup $lookup): JsonResponse
    {
        return response()->json($lookup->handle($request->user(), $request->query()));
    }
}

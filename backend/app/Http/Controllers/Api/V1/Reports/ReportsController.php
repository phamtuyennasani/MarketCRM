<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Reporting\Services\ReportExportService;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ReportsController extends Controller
{
    public function show(Request $request, string $kind, ReportQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->read($request->user(), $kind, $request->query())]);
    }

    public function export(Request $request, string $kind, ReportExportService $exports): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);

        return response()->json(['data' => $exports->create($request->user(), $kind, $key, $input)]);
    }

    public function download(Request $request, string $export, ReportExportService $exports): BinaryFileResponse
    {
        $file = $exports->download($request->user(), $export);

        return response()->download($file['path'], $file['filename'], ['Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-SHA256' => $file['sha256']]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class FinancialReportsController extends Controller
{
    public function show(Request $request, string $kind, FinancialReportQuery $query): JsonResponse
    {
        $report = $query->read($request->user(), $this->kind($kind), $request->query());

        return response()->json(['data' => $report])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, string $kind, FinancialReportExportService $exports): JsonResponse
    {
        $key = IdempotencyKey::fromRequest($request);
        $input = $request->isJson() ? $request->json()->all() : $request->request->all();
        unset($input['request_key']);
        $record = $exports->create($request->user(), $this->kind($kind), $key, $input);

        return response()->json(['data' => $record])->header('Cache-Control', 'private, no-store');
    }

    public function download(Request $request, string $export, FinancialReportExportService $exports): BinaryFileResponse
    {
        $file = $exports->download($request->user(), $export);

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-SHA256' => $file['sha256'],
        ]);
    }

    private function kind(string $slug): string
    {
        return FinancialReportKinds::SLUGS[$slug] ?? abort(404);
    }
}

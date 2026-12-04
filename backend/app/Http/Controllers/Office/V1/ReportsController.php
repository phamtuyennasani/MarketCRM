<?php

declare(strict_types=1);

namespace App\Http\Controllers\Office\V1;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Reporting\Services\ReportExportService;
use App\Support\Http\IdempotencyKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ReportsController extends Controller
{
    public function __construct(
        private OfficeSiteScope $scope,
        private ReportQuery $operational,
        private ReportExportService $operationalExports,
        private FinancialReportQuery $financial,
        private FinancialReportExportService $financialExports,
    ) {}

    public function showOperational(Request $request, string $kind): JsonResponse
    {
        return response()->json(['data' => $this->operational->read($this->scope->actor($request), $kind, $request->query())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function exportOperational(Request $request, string $kind): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);

        return response()->json(['data' => $this->operationalExports->create($actor, $kind, $key, $this->scope->body($request))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function downloadOperational(Request $request, string $export): BinaryFileResponse
    {
        $file = $this->operationalExports->download($this->scope->actor($request), $export);

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-SHA256' => $file['sha256'],
        ]);
    }

    public function showFinancial(Request $request, string $kind): JsonResponse
    {
        $resolved = $this->financialKind($kind);

        return response()->json(['data' => $this->financial->read($this->scope->actor($request), $resolved, $request->query())])
            ->header('Cache-Control', 'private, no-store');
    }

    public function exportFinancial(Request $request, string $kind): JsonResponse
    {
        $actor = $this->scope->actor($request);
        $key = IdempotencyKey::fromRequest($request);
        $resolved = $this->financialKind($kind);

        return response()->json(['data' => $this->financialExports->create($actor, $resolved, $key, $this->scope->body($request))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function downloadFinancial(Request $request, string $export): BinaryFileResponse
    {
        $file = $this->financialExports->download($this->scope->actor($request), $export);

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => $file['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-SHA256' => $file['sha256'],
        ]);
    }

    private function financialKind(string $slug): string
    {
        return FinancialReportKinds::SLUGS[$slug] ?? abort(404);
    }
}

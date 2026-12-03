<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\RefundObligation;
use App\Models\ReportExport;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use Illuminate\Support\Facades\Storage;

final class RefundReportPrivacyTest extends FinancialReportApiTestCase
{
    public function test_actual_payout_delivery_reference_is_customer_private_in_nested_http_report_and_durable_csv(): void
    {
        Storage::fake('local');
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $obligation = RefundObligation::query()->sole();
        $reference = 'B18-PRIVATE-DELIVERY-CUSTOMER-9382';
        $intent = $this->createIntent($obligation, '100000', 'b18-private-intent', $reference);
        app(PostRefundPayout::class)->handle($this->actor, 'b18-private-payout', $this->confirmationInput($intent));
        $limited = $this->cashActor(['reports.view', 'reports.export', 'payments.view']);
        $query = app(FinancialReportQuery::class);
        $before = $this->rowDigests();
        $public = $query->read($limited, 'pay_refunds', $this->financialInput());
        $full = $query->read($this->actor, 'pay_refunds', $this->financialInput());
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(['100000', '100000'], [$public['summary']['actual_paid_amount'], $public['summary']['remaining_amount']]);
        $this->assertFalse($public['scope']['customer_details']);
        $this->assertStringNotContainsString($reference, json_encode($public, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('"delivery_reference"', json_encode($public, JSON_THROW_ON_ERROR));
        $this->assertSame($reference, $full['rows'][0]['payouts'][0]['delivery_reference']);
        $this->assertSame($public['summary'], $full['summary']);

        $this->authenticateApiDevice($limited);
        $http = $this->getJson('/api/v1/reports/payments/refunds?'.http_build_query($this->financialInput()))->assertOk()->json('data');
        $this->assertStringNotContainsString($reference, json_encode($http, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('"delivery_reference"', json_encode($http, JSON_THROW_ON_ERROR));
        $this->assertSame($public['source_fingerprint'], $http['source_fingerprint']);

        $service = app(FinancialReportExportService::class);
        $safeExport = $service->create($limited, 'pay_refunds', 'b18-private-export', $this->exportInput($public));
        $fullExport = $service->create($this->actor, 'pay_refunds', 'b18-full-export', $this->exportInput($full));
        $safeRecord = ReportExport::query()->findOrFail($safeExport['export_id']);
        $fullRecord = ReportExport::query()->findOrFail($fullExport['export_id']);
        $this->assertStringNotContainsString($reference, $safeRecord->csv_content);
        $this->assertStringNotContainsString('delivery_reference', $safeRecord->csv_content);
        $this->assertStringNotContainsString($reference, json_encode($safeRecord->result_snapshot, JSON_THROW_ON_ERROR));
        $this->assertStringContainsString($reference, $fullRecord->csv_content);
        $this->assertSame($safeExport['sha256'], hash('sha256', $safeRecord->csv_content));
        $file = $service->download($limited, $safeExport['export_id']);
        $this->assertStringNotContainsString($reference, file_get_contents($file['path']));
        $this->assertSame($safeExport['sha256'], hash_file('sha256', $file['path']));
        $this->assertLedgersReconcile();
    }
}

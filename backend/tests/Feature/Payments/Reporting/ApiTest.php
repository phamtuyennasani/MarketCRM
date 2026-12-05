<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\RefundObligation;
use App\Models\ReportExport;
use App\Models\Sale;
use App\Models\Site;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ApiTest extends FinancialReportApiTestCase
{
    public function test_six_http_families_read_actual_collection_debt_and_cash_without_writing_business_history(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->authenticateApiDevice($this->actor);
        $before = $this->httpDigests();
        $reports = [];
        foreach (['revenue', 'collections', 'receivables', 'refunds', 'cash', 'handovers'] as $slug) {
            $input = $this->financialInput();
            if ($slug === 'receivables') {
                $input['customer_id'] = $this->customer->id;
            }
            $reports[$slug] = $this->getJson('/api/v1/reports/payments/'.$slug.'?'.http_build_query($input))
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.kind', 'pay_'.$slug)->json('data');
            $this->assertNoPrivateReportFacts($reports[$slug]);
        }
        $this->assertSame(['0', '500000', '500000'], array_map(fn (string $key): string => $reports['collections']['summary'][$key],
            ['current_sale_amount', 'debt_collection_amount', 'retained_amount']));
        $this->assertSame(['500000', 1, 1], [$reports['receivables']['summary']['closing_amount'],
            $reports['receivables']['summary']['customer_count'], $reports['receivables']['summary']['site_count']]);
        $this->assertSame('500000', $reports['cash']['rows'][0]['expected_amount']);
        $this->assertSame('0', $reports['refunds']['summary']['actual_paid_amount']);
        $this->assertSame(0, $reports['handovers']['summary']['root_count']);
        $this->assertSame(['0', 0], [$reports['revenue']['summary']['net_sales_amount'], $reports['revenue']['summary']['orders_count']]);
        $this->assertSame($before, $this->httpDigests());
    }

    #[DataProvider('invalidFilters')]
    public function test_http_rejects_unknown_or_wrong_family_and_incomplete_filters_without_any_write(string $slug, string $vector): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->authenticateApiDevice($this->actor);
        $input = $this->financialInput();
        $input = match ($vector) {
            'collector' => [...$input, 'collector_id' => $this->actor->id],
            'customer' => [...$input, 'customer_id' => $this->customer->id],
            'mode' => [...$input, 'mode' => 'CURRENT_BALANCE'],
            'range' => [...$input, 'from_at' => $input['as_of']],
            'mixed' => [...$input, 'business_period_id' => $this->checkoutSession->business_period_id,
                'from_at' => $input['as_of'], 'to_at' => '2030-01-01T00:00:00.000000Z'],
            default => [...$input, 'include_manifest' => true],
        };
        $before = $this->httpDigests();
        $this->getJson('/api/v1/reports/payments/'.$slug.'?'.http_build_query($input))->assertUnprocessable();
        $this->assertSame($before, $this->httpDigests());
    }

    /** @return array<string,array{string,string}> */
    public static function invalidFilters(): array
    {
        return ['collector on revenue' => ['revenue', 'collector'], 'customer on cash' => ['cash', 'customer'],
            'wrong mode' => ['collections', 'mode'], 'incomplete date range' => ['collections', 'range'],
            'mixed period and dates' => ['collections', 'mixed'], 'private field' => ['collections', 'private']];
    }

    public function test_payment_reporter_without_profile_sales_or_cash_rights_gets_only_safe_money_and_cannot_expand_scope(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $reader = $this->cashActor(['reports.view', 'payments.view']);
        $this->authenticateApiDevice($reader);
        $url = '/api/v1/reports/payments/collections?'.http_build_query($this->financialInput());
        $data = $this->getJson($url)->assertOk()->assertJsonPath('data.summary.retained_amount', '500000')->json('data');
        $this->assertNoReportCustomerIdentity($data);
        $this->assertStringNotContainsString($this->customer->name, json_encode($data, JSON_THROW_ON_ERROR));
        foreach (['revenue', 'receivables', 'cash', 'handovers'] as $slug) {
            $this->getJson('/api/v1/reports/payments/'.$slug.'?'.http_build_query($this->financialInput()))->assertForbidden();
        }
        $this->getJson($url.'&seller_id='.$this->actor->id)->assertForbidden();
        $other = Site::factory()->create();
        $input = [...$this->financialInput(), 'site_ids' => [$this->site->id, $other->id]];
        $this->getJson('/api/v1/reports/payments/collections?'.http_build_query($input))->assertForbidden();
        $reader->sites()->detach();
        $this->getJson($url)->assertForbidden();
    }

    public function test_http_handover_report_keeps_actual_acceptance_distinct_from_sent_and_unresolved(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver, '400000');
        app(ReceiveCashHandover::class)->handle($receiver, 'report-http-actual', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'actual_amount' => '300000', 'evidence_note' => 'Tôi đã thực nhận 300000; phần chưa nhận vẫn chờ.']);
        $this->authenticateApiDevice($this->actor);
        $before = $this->httpDigests();
        $data = $this->getJson('/api/v1/reports/payments/handovers?'.http_build_query($this->financialInput()))
            ->assertOk()->assertJsonPath('data.summary.sent_amount', '500000')->assertJsonPath('data.summary.accepted_amount', '300000')
            ->assertJsonPath('data.summary.outstanding_amount', '200000')->json('data');
        $this->assertSame('500000', $this->checkoutSession->fresh()->posted_balance);
        $this->assertStringContainsString('/crm/cash-handovers/'.$handover->id, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $this->assertNoPrivateReportFacts($data);
        $this->assertSame($before, $this->httpDigests());
    }

    public function test_http_export_and_lookup_replay_original_artifact_after_new_source_but_recheck_owner_and_current_rights(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->authenticateApiDevice($this->actor);
        $url = '/api/v1/reports/payments/collections';
        $screen = $this->getJson($url.'?'.http_build_query($this->financialInput()))->assertOk()->json('data');
        $body = $this->exportInput($screen);
        $money = $this->rowDigests(['cash_events', 'cash_sessions', 'receivable_entries']);
        $created = $this->postJson($url.'/exports', $body, ['Idempotency-Key' => 'report-http-export'])->assertOk()->json('data');
        $this->assertSame($money, $this->rowDigests(array_keys($money)));
        $this->collect('100000', 'report-after-export');
        $before = $this->httpDigests();
        $replay = $this->postJson($url.'/exports', $body, ['Idempotency-Key' => 'report-http-export'])->assertOk()->json('data');
        $this->assertRefundResult($created, $replay);
        $lookup = $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => 'financial-reports.export.create',
            'request_key' => 'report-http-export', 'site_id' => $this->site->id]))->assertOk()->json();
        $this->assertSame($created['export_id'], $lookup['export_id']);
        $this->assertSame(1, ReportExport::query()->count());
        $this->assertSame($before, $this->httpDigests());
        $download = $this->get($created['download_url'])->assertOk()->assertHeader('X-Content-SHA256', $created['sha256']);
        $this->assertInstanceOf(BinaryFileResponse::class, $download->baseResponse);
        $this->assertSame($created['sha256'], hash_file('sha256', $download->baseResponse->getFile()->getPathname()));
        $other = $this->cashActor(['reports.view', 'payments.view', 'customers.view', 'sales.view', 'cash.view']);
        $this->authenticateApiDevice($other);
        $this->get($created['download_url'])->assertForbidden();
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => 'financial-reports.export.create',
            'request_key' => 'report-http-export', 'site_id' => $this->site->id]))->assertNotFound();
    }

    public function test_http_stale_export_returns_409_without_claim_artifact_or_file_and_unknown_slug_is_404(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->authenticateApiDevice($this->actor);
        $url = '/api/v1/reports/payments/collections';
        $screen = $this->getJson($url.'?'.http_build_query($this->financialInput()))->assertOk()->json('data');
        $this->collect('100000', 'report-stale-source');
        $before = $this->httpDigests();
        $this->postJson($url.'/exports', $this->exportInput($screen), ['Idempotency-Key' => 'report-http-stale'])
            ->assertConflict()->assertJsonPath('code', 'FINANCIAL_REPORT_STALE');
        $this->assertSame($before, $this->httpDigests());
        $this->assertSame(0, ReportExport::query()->count());
        $this->getJson('/api/v1/reports/payments/not-a-financial-kind')->assertNotFound();
    }

    public function test_refund_report_redacts_the_actual_delivery_reference_without_profile_rights_but_preserves_reserved_money(): void
    {
        $this->prepareCheckout();
        $sale = $this->checkout('400000');
        $resolution = $this->receiveHistoricalManualSplitReturn(Sale::query()->whereKey($sale['document_id'])->firstOrFail());
        $approved = $this->approveReturn($this->returnApprovalInput($resolution, '200000', '0', '400000', '0'));
        $obligation = RefundObligation::query()->whereKey($approved['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation, '100000', 'http-private-delivery-intent', 'PRIVATE-CUSTOMER-DELIVERY-REFERENCE');
        app(PostRefundPayout::class)->handle($this->actor, 'http-private-actual-delivery', $this->confirmationInput($intent, '100000'));
        $this->createIntent($obligation->fresh(), '50000', 'http-private-second-intent', 'PRIVATE-SECOND-RESERVATION');
        $url = '/api/v1/reports/payments/refunds?'.http_build_query($this->financialInput());
        $this->authenticateApiDevice($this->actor);
        $full = $this->getJson($url)->assertOk()->assertJsonPath('data.summary.reserved_amount', '50000')->json('data');
        $this->assertStringContainsString('PRIVATE-CUSTOMER-DELIVERY-REFERENCE', json_encode($full, JSON_THROW_ON_ERROR));
        $reader = $this->cashActor(['reports.view', 'payments.view']);
        $this->authenticateApiDevice($reader);
        $before = $this->httpDigests();
        $safe = $this->getJson($url)->assertOk()->assertJsonPath('data.summary.reserved_amount', '50000')
            ->assertJsonPath('data.summary.remaining_amount', '100000')->assertJsonPath('data.summary.actual_paid_amount', '100000')->json('data');
        $this->assertNoReportCustomerIdentity($safe);
        $this->assertStringNotContainsString('PRIVATE-CUSTOMER-DELIVERY-REFERENCE', json_encode($safe, JSON_THROW_ON_ERROR));
        $this->assertSame($before, $this->httpDigests());
    }
}

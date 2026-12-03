<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\Site;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Modules\Payments\Queries\PaymentReceiptQuery;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Support\Errors\DomainError;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QueryTest extends CorrectionsApiTestCase
{
    public function test_reading_an_uncorrected_receipt_is_pure_and_does_not_materialize_a_root(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $before = $this->rowDigests();
        $state = app(SettlementCorrectionQuery::class)->receipt($this->actor, $receipt->id);
        $this->assertSame(1, $state['source_version']);
        $this->assertSame([], $state['history']);
        $this->assertSame($state['original'], $state['effective']);
        $this->assertSame('300000', $state['effective']['retained']);
        $this->assertDatabaseCount('settlement_correction_roots', 0);
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
    }

    public function test_partial_attribution_is_multiple_and_all_nested_customer_sale_cash_references_are_redacted(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '1000000');
        $source = $this->createCorrection($this->correctionCustomerInput($receipt, '100000'));
        $this->approveCorrection($source);
        $reader = $this->correctionActor(['payments.view']);
        $query = app(SettlementCorrectionQuery::class);
        $before = $this->rowDigests();
        $state = $query->receipt($this->actor, $receipt->id);
        $this->assertSame('MULTIPLE', $state['attribution']);
        $this->assertNull($state['effective_customer_id']);
        $this->assertCount(2, $state['attributions']);
        $this->assertEqualsCanonicalizing([$this->customer->id, $this->correctCustomer?->id], array_column($state['attributions'], 'customer_id'));
        $this->assertEqualsCanonicalizing(['100000', '200000'], array_column($state['attributions'], 'amount'));
        $redacted = $query->show($reader, $source->id);
        $this->assertSafeRead($redacted);
        $this->assertSafeRead($query->listing($reader, ['site_id' => $this->site->id]));
        $this->assertSame('MULTIPLE', $redacted['settlement']['attribution']);
        $this->assertSame('300000', $redacted['settlement']['effective']['retained']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_customer_account_receipt_history_filters_current_segments_instead_of_assigning_full_receipt_to_the_header(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '1000000');
        $source = $this->createCorrection($this->correctionCustomerInput($receipt, '100000'));
        $this->approveCorrection($source);
        $before = $this->rowDigests();
        $query = app(CustomerAccountQuery::class);
        $page = PageParameters::fromArray(['per_page' => 20]);
        $wrong = $query->show($this->actor, $this->account()->id, $page)['receipt_history'];
        $correctAccount = CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer?->id)->sole();
        $correct = $query->show($this->actor, $correctAccount->id, $page)['receipt_history'];
        $this->assertSame('200000', $wrong['data'][0]['attributed_debt_collection']);
        $this->assertSame('100000', $correct['data'][0]['attributed_debt_collection']);
        $this->assertSame('300000', $correct['data'][0]['receipt_effective_retained']);
        $this->assertSame([$this->customer->id], array_column($wrong['data'][0]['attributions'], 'customer_id'));
        $this->assertSame([$this->correctCustomer?->id], array_column($correct['data'][0]['attributions'], 'customer_id'));
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_foreign_scope_checks_only_identity_before_reading_correction_or_receipt_money(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $reader = $this->correctionActor(['payments.view'], Site::factory()->create());
        $queries = [];
        DB::listen(function (QueryExecuted $event) use (&$queries): void {
            if ($event->connectionName === 'mysql_report') {
                $queries[] = strtolower($event->sql);
            }
        });
        try {
            foreach (['show' => $source->id, 'receipt' => $receipt->id] as $method => $id) {
                $queries = [];
                try {
                    app(SettlementCorrectionQuery::class)->{$method}($reader, $id);
                    $this->fail('Cross-site financial read must be denied.');
                } catch (AuthorizationException) {
                    $this->assertCount(1, $queries);
                    $this->assertStringContainsString('select `id`, `site_id`', $queries[0]);
                    $this->assertStringNotContainsString('amount', $queries[0]);
                }
            }
        } finally {
            DB::connection()->getEventDispatcher()?->forget(QueryExecuted::class);
        }
        $this->assertSame(0, DB::connection('mysql_report')->transactionLevel());
    }

    public function test_history_and_original_receipt_composition_survive_runtime_off_inactive_site_and_current_acl_revocation(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $this->approveCorrection($source);
        $reader = $this->correctionActor(['payments.view']);
        config(['payments.enabled' => false]);
        $this->site->update(['is_active' => false]);
        $before = $this->rowDigests();
        $detail = app(PaymentReceiptQuery::class)->show($reader, $receipt->id);
        $this->assertSame('300000', $detail['retained_amount']);
        $this->assertSame('200000', $detail['settlement']['effective']['retained']);
        $this->assertSame($before, $this->rowDigests());
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'payments.view')->sole()->id);
        $this->expectException(AuthorizationException::class);
        app(SettlementCorrectionQuery::class)->show($reader, $source->id);
    }

    public function test_query_rejects_corrupt_persisted_source_instead_of_displaying_unverified_money(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        DB::table('settlement_corrections')->where('id', $source->id)->update(['request_reason' => 'Forged independent field']);
        $before = $this->rowDigests();
        try {
            app(SettlementCorrectionQuery::class)->show($this->actor, $source->id);
            $this->fail('A corrupt source must not be rendered as financial truth.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_REQUEST_IDENTITY', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_listing_is_bounded_strict_and_never_filters_by_an_unproven_customer_header(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $this->createCorrection($this->correctionAmountInput($receipt));
        $query = app(SettlementCorrectionQuery::class);
        $page = $query->listing($this->actor, ['site_id' => $this->site->id, 'status' => 'PENDING_APPROVAL', 'per_page' => 1]);
        $this->assertCount(1, $page['data']);
        $this->assertSame(1, $page['meta']['total']);
        $this->expectException(ValidationException::class);
        $query->listing($this->actor, ['site_id' => $this->site->id, 'customer_id' => $this->customer->id]);
    }
}

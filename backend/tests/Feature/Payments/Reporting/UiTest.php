<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Livewire\Reports\Payments\CustomerSummary;
use App\Livewire\Reports\Payments\ReportPage;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\Site;
use App\Models\User;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Livewire\Livewire;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

final class UiTest extends FinancialReportApiTestCase
{
    public function test_six_crm_reports_render_human_money_and_links_without_writing_history(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $before = $this->httpDigests();
        foreach (FinancialReportKinds::SLUGS as $slug => $kind) {
            $page = $this->get('/crm/reports/payments/'.$slug)->assertOk()->assertSee(FinancialReportKinds::LABELS[$kind])
                ->assertSee('Chuẩn bị CSV từ màn đã xem')->assertSee('Sau đối soát')->assertSee('Biên bản đã chốt')
                ->assertDontSee('source_manifest')->assertDontSee('payload_hash');
            if ($slug === 'collections') {
                $page->assertSee('500.000 đ')->assertSee($this->customer->name)->assertSee('/crm/payment-receipts/', false);
            }
            if ($slug === 'cash') {
                $page->assertSee('financial-cash-date-scope', false)
                    ->assertSee('từ thời điểm bắt đầu (bao gồm) tới thời điểm kết thúc (không bao gồm)')
                    ->assertSee('Số dư và số kiểm quỹ vẫn tại cùng mốc dữ liệu')
                    ->assertSee('tổng thu/chi chỉ tính phát sinh trong khoảng, không cộng số dư cuối các ca');
            } else {
                $page->assertDontSee('financial-cash-date-scope', false);
            }
        }
        $this->get('/crm/customers/'.$this->customer->id)->assertOk()->assertSee('Tổng hợp tài chính theo khách')
            ->assertSee('customer_id='.$this->customer->id, false)->assertSee('site_ids', false);
        $this->get('/crm/customer-accounts/'.$this->account()->id)->assertOk()->assertSee('Tổng hợp tài chính theo khách');
        $this->get('/crm/dashboard')->assertOk()->assertSee('Báo cáo tiền và công nợ');
        $this->assertSame($before, $this->httpDigests());
    }

    public function test_livewire_export_keeps_the_displayed_filter_and_fingerprint_then_rejects_a_changed_source(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(ReportPage::class, ['kind' => 'collections']);
        $filters = $form->get('displayedFilters');
        $fingerprint = $form->get('displayedFingerprint');
        $this->collect('100000', 'ui-report-after-screen');
        $form->call('prepareExport')->assertSet('exportInput', [...$filters, 'expected_source_fingerprint' => $fingerprint]);
        $this->assertNotSame($fingerprint, $form->get('displayedFingerprint'));
        $before = $this->httpDigests();
        $form->call('exportCsv')->assertSet('exportInput', [])->assertSet('exportUnknown', false)->assertSet('exportId', null)
            ->assertSee('Nguồn báo cáo đã thay đổi');
        $this->assertSame($before, $this->httpDigests());
        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_lost_committed_export_response_keeps_same_key_and_lookup_resolves_exact_artifact_without_a_second_write(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(ReportPage::class, ['kind' => 'collections'])->call('prepareExport');
        $key = $form->get('exportKey');
        $input = $form->get('exportInput');
        $real = app(FinancialReportExportService::class);
        app()->instance(FinancialReportExportService::class, new FinancialExportResponseLoss($real));
        try {
            $form->call('exportCsv')->assertSet('exportUnknown', true)->assertSet('exportKey', $key)->assertSet('exportInput', $input)
                ->assertSee('Chưa rõ kết quả lưu CSV');
            $record = ReportExport::query()->sole();
            $this->assertSame($this->actor->id, $record->created_by);
        } finally {
            app()->instance(FinancialReportExportService::class, $real);
        }
        $before = $this->httpDigests();
        $form->call('lookupExport')->assertSet('exportUnknown', false)->assertSet('exportInput', [])->assertSet('exportKey', $key)
            ->assertSet('exportId', $record->id)->assertSee('Tải CSV đã lưu');
        $this->assertSame($before, $this->httpDigests());
        $this->assertDatabaseCount('report_exports', 1);
        $this->assertSame('500000', $this->checkoutSession->fresh()->posted_balance);
    }

    public function test_payment_only_livewire_reader_cannot_see_customer_names_or_gain_rights_by_switching_family(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $reader = $this->cashActor(['reports.view', 'payments.view']);
        $this->actingAs($reader)->withSession(['crm.site_id' => $this->site->id]);
        $page = Livewire::test(ReportPage::class, ['kind' => 'collections'])->assertSee('500.000 đ')
            ->assertDontSee($this->customer->name)->assertDontSee($this->customer->code)->assertDontSee($this->customer->id)
            ->assertDontSee('financial-report-customer', false)->assertDontSee('financial-report-seller', false);
        $this->get('/crm/reports/payments/cash')->assertForbidden();
        $this->get('/crm/reports/payments/receivables')->assertForbidden();
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'payments.view')->sole()->id);
        $page->call('refreshNow')->assertForbidden();
    }

    public function test_incomplete_period_choices_do_not_silently_render_or_export_an_all_period_report(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $before = $this->httpDigests();
        Livewire::test(ReportPage::class, ['kind' => 'collections'])->set('rangeMode', 'ONE')
            ->assertHasErrors(['business_period_id'])->assertDontSee('financial-report-result', false)
            ->set('rangeMode', 'RANGE')->assertHasErrors(['from_period_id', 'to_period_id'])->assertDontSee('financial-report-result', false);
        $this->assertSame($before, $this->httpDigests());
        $this->assertDatabaseCount('report_exports', 0);
    }

    public function test_definitive_export_limit_releases_preparation_so_the_user_can_narrow_and_confirm_again(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(ReportPage::class, ['kind' => 'collections'])->call('prepareExport');
        $oldKey = $form->get('exportKey');
        $real = app(FinancialReportExportService::class);
        $before = $this->httpDigests();
        app()->instance(FinancialReportExportService::class, new DefinitiveFinancialExportLimit);
        try {
            $form->call('exportCsv')->assertSet('exportInput', [])->assertSet('exportUnknown', false)
                ->assertSee('Bản CSV vượt 20.000 dòng hoặc 5 MiB');
            $this->assertSame($before, $this->httpDigests());
            $this->assertDatabaseCount('report_exports', 0);
        } finally {
            app()->instance(FinancialReportExportService::class, $real);
        }
        $form->set('customerId', $this->customer->id)->call('applyFilters')->call('prepareExport');
        $this->assertNotSame($oldKey, $form->get('exportKey'));
        $form->assertSet('exportInput.customer_id', $this->customer->id)->call('exportCsv')->assertSet('exportUnknown', false);
        $this->assertNotNull($form->get('exportId'));
        $this->assertDatabaseCount('report_exports', 1);
    }

    public function test_customer_profile_aggregates_current_authorized_sites_at_one_instant_and_marks_missing_opening_unknown(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $second = Site::factory()->create(['name' => 'Điểm chưa có nợ đầu của khách']);
        $this->actor->sites()->attach($second);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $before = $this->httpDigests();
        $profile = Livewire::test(CustomerSummary::class, ['customer' => $this->customer->id])
            ->assertSee('Tổng nợ đã xác định')->assertSee('500.000 đ')->assertSee($this->site->name)->assertSee($second->name)
            ->assertSee('Chưa xác định')->assertSee('không coi', false);
        $asOf = $profile->get('asOf');
        foreach ([$this->site->id, $second->id, $this->customer->id] as $id) {
            $profile->assertSee($id, false);
        }
        $this->assertSame($before, $this->httpDigests());
        app()->instance(Clock::class, new FrozenClock((new DateTimeImmutable($asOf))->modify('+1 hour')));
        $this->collect('100000', 'ui-profile-later-collection');
        $profile->call('$refresh')->assertSet('asOf', $asOf)->assertSee('500.000 đ');
        $this->actor->sites()->detach($second);
        $profile->call('$refresh')->assertDontSee($second->name)->assertSee('Tổng nợ trong quyền');
        Livewire::test(CustomerSummary::class, ['customer' => $this->customer->id])->assertSee('400.000 đ')->assertDontSee($second->name);
    }
}

/** Lose transport only after the real export and its Runner claim committed. */
final class FinancialExportResponseLoss
{
    public function __construct(private FinancialReportExportService $real) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(User $actor, string $kind, string $key, array $input): array
    {
        $this->real->create($actor, $kind, $key, $input);
        throw new RuntimeException('Lost actual committed financial export response.');
    }
}

/** Known CSV bounds fail before artifact creation; unknown transport faults use the separate real-commit case. */
final class DefinitiveFinancialExportLimit
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function create(User $actor, string $kind, string $key, array $input): array
    {
        throw new DomainError('FINANCIAL_REPORT_EXPORT_LIMIT', 'Bản CSV vượt 20.000 dòng hoặc 5 MiB. Hãy chọn phạm vi hẹp hơn.', 422);
    }
}

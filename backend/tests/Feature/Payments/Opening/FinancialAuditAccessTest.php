<?php

namespace Tests\Feature\Payments\Opening;

use App\Livewire\Reports\AuditPage;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class FinancialAuditAccessTest extends OpeningTestCase
{
    public function test_receivable_audit_rechecks_read_permission_after_administrator_keeps_all_core_views(): void
    {
        $this->frozen();
        $this->opening('987654321');
        $row = AuditLog::query()->where('operation', 'receivables.opening.post')->where('action', 'receivables.opening.posted')->sole();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $page = Livewire::test(AuditPage::class, ['audit' => $row->id])->assertSee('987654321');
        $this->revoke('payments.view');
        $page->call('$refresh')->assertSee('ngoài quyền xem')->assertDontSee('987654321');
        $this->get(route('crm.audit.show', $row))->assertOk()->assertDontSee('987654321');
        $this->activateFixture();
        $this->nativeCustomer('AUDIT-NATIVE');
        $provenance = AuditLog::query()->where('operation', 'catalog.customers.save')->where('action', 'payments.customer.provenance.recorded')->sole();
        Livewire::test(AuditPage::class, ['audit' => $provenance->id])->assertSee('ngoài quyền xem')->assertDontSee('NEW_CUSTOMER_ZERO');
    }

    public function test_cash_audit_needs_cash_view_independently_of_debt_view_or_source_write_permission(): void
    {
        $giver = User::factory()->create();
        $giver->sites()->attach($this->site);
        app(ConfirmCashSource::class)->handle($this->actor, 'audit-cash-source', ['site_id' => $this->site->id, 'code' => 'AUDIT-SOURCE',
            'confirmed_amount' => '7654321', 'giver_id' => $giver->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Đã nhận nguồn tiền mặt']);
        $row = AuditLog::query()->where('operation', 'cash.sources.confirm')->where('action', 'cash.sources.confirm')->sole();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $this->revoke('payments.view');
        $page = Livewire::test(AuditPage::class, ['audit' => $row->id])->assertSee('7654321');
        $this->revoke('cash.view');
        $page->call('$refresh')->assertSee('ngoài quyền xem')->assertDontSee('7654321');
    }

    public function test_core_profile_hides_financial_audit_payload_without_querying_financial_tables(): void
    {
        $this->frozen();
        $this->opening('87654321');
        $row = AuditLog::query()->where('operation', 'receivables.opening.post')->where('action', 'receivables.opening.posted')->sole();
        config(['crm.schema_profile' => 'core']);
        $queries = [];
        DB::listen(static function (QueryExecuted $event) use (&$queries): void {
            if (preg_match('/\b(customer_site_accounts|customer_financial_provenance|receivable\w*|opening_receivables|site_payment_settings|cash_sources|cash_source_uses|cash_sessions|cash_events)\b/i', $event->sql)) {
                $queries[] = $event->sql;
            }
        });
        try {
            $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
            Livewire::test(AuditPage::class, ['audit' => $row->id])->assertSee('ngoài quyền xem')->assertDontSee('87654321');
            $this->assertSame([], $queries);
        } finally {
            config(['crm.schema_profile' => 'full']);
        }
    }

    private function revoke(string $permission): void
    {
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', $permission)->sole());
    }
}

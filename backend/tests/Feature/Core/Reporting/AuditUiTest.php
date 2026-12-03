<?php

namespace Tests\Feature\Core\Reporting;

use App\Livewire\Reports\AuditPage;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Site;
use App\Support\Clock\Clock;
use Livewire\Livewire;

class AuditUiTest extends ValuationTestCase
{
    public function test_audit_list_defaults_to_authorized_sites_and_global_items_with_an_independent_site_filter(): void
    {
        $other = Site::factory()->create();
        $outside = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $this->entry($this->site->id, 'audit-local');
        $this->entry($other->id, 'audit-second');
        $this->entry($outside->id, 'audit-outside');
        $this->entry(null, 'audit-global');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);

        Livewire::test(AuditPage::class)->assertSee('audit-local')->assertSee('audit-second')->assertSee('audit-global')->assertDontSee('audit-outside')
            ->set('siteId', $other->id)->call('applyFilters')->assertSee('audit-second')->assertDontSee('audit-local')->assertDontSee('audit-global')
            ->set('siteId', $outside->id)->assertForbidden();
        $this->assertSame($this->site->id, session('crm.site_id'));
    }

    public function test_admin_reads_scoped_source_actor_before_after_and_redacts_legacy_secrets(): void
    {
        $row = $this->entry($this->site->id);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(AuditPage::class, ['audit' => $row->id])->assertSee('inventory.lot-cost.post')->assertSee('safe-value')->assertSee('audit-request')
            ->assertDontSee('legacy-password-secret')->assertDontSee('legacy-access-token-secret');
    }

    public function test_direct_url_cannot_read_an_unassigned_site_and_revoked_cost_rights_block_sensitive_audit(): void
    {
        $row = $this->entry(Site::factory()->create()->id);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(AuditPage::class, ['audit' => $row->id])->assertNotFound();
        $own = $this->entry($this->site->id);
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'costs.view')->sole()->id);
        Livewire::test(AuditPage::class, ['audit' => $own->id])->assertForbidden();
    }

    public function test_audit_requires_administration_permission_and_global_payload_cannot_bypass_domain_rights(): void
    {
        $row = $this->entry(null);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => null]);
        Livewire::test(AuditPage::class, ['audit' => $row->id])->assertSee('ngoài quyền xem')->assertDontSee('safe-value');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'customers.manage')->sole()->id);
        Livewire::test(AuditPage::class, ['audit' => $row->id])->assertSee('ngoài quyền xem')->assertDontSee('safe-value');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'identity.manage')->sole()->id);
        Livewire::test(AuditPage::class)->assertForbidden();
    }

    private function entry(?string $site, string $requestKey = 'audit-request'): AuditLog
    {
        return AuditLog::query()->create(['actor_user_id' => $this->actor->id, 'site_id' => $site, 'operation' => 'inventory.lot-cost.post',
            'request_key' => $requestKey, 'action' => 'inventory.lot-cost.post', 'document_id' => fake()->uuid(),
            'before_data' => ['unit_cost' => 'safe-value', 'password' => 'legacy-password-secret'],
            'after_data' => ['unit_cost' => 'safe-value', 'access_token' => 'legacy-access-token-secret'], 'recorded_at' => app(Clock::class)->now()]);
    }
}

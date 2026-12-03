<?php

namespace Tests\Feature\Core\Shifts;

use App\Livewire\Context\OperatingContext;
use App\Models\BusinessPeriod;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Livewire\Livewire;
use Tests\Support\UsesCommittedTransferDatabase;

class OperatingContextTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::where('code', 'staff')->sole());
        $this->site = Site::factory()->create();
        $this->actor->sites()->attach($this->site);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
    }

    public function test_header_keeps_the_selected_sites_open_shift_in_its_closing_period(): void
    {
        $old = BusinessPeriod::factory()->create(['start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'label' => 'Kỳ cũ còn vận hành', 'status' => 'CLOSING']);
        BusinessPeriod::factory()->active()->create(['start_date' => '2026-12-02', 'end_date' => '2026-12-03', 'label' => 'Kỳ mới toàn chợ']);
        Shift::factory()->create(['site_id' => $this->site->id, 'business_period_id' => $old->id]);
        Livewire::test(OperatingContext::class)->assertSee('Kỳ cũ còn vận hành')->assertDontSee('Kỳ mới toàn chợ')->assertSee('Đang mở')->assertSee('Chỉ kho');
    }

    public function test_header_shows_the_active_market_period_when_selected_site_has_not_opened(): void
    {
        BusinessPeriod::factory()->active()->create(['label' => 'Kỳ chung đang kích hoạt']);
        Livewire::test(OperatingContext::class)->assertSee('Kỳ chung đang kích hoạt')->assertSee('Chưa mở')->assertSee('Chưa chọn');
    }

    public function test_current_permissions_are_rechecked_when_polling_an_open_header(): void
    {
        $period = BusinessPeriod::factory()->active()->create(['label' => 'Kỳ không được đọc sau thu hồi']);
        Shift::factory()->counting()->create(['site_id' => $this->site->id, 'business_period_id' => $period->id]);
        $component = Livewire::test(OperatingContext::class)->assertSee($period->label)->assertSee('Đang kiểm kê');
        $this->actor->roles()->detach();
        $component->call('$refresh')->assertDontSee($period->label)->assertDontSee('Đang kiểm kê')->assertSee('Chưa có kỳ được chọn');
    }

    public function test_forged_context_does_not_reveal_an_unassigned_sites_shift(): void
    {
        $other = Site::factory()->create();
        $period = BusinessPeriod::factory()->active()->create(['label' => 'Kỳ của điểm không được giao']);
        Shift::factory()->create(['site_id' => $other->id, 'business_period_id' => $period->id]);
        $this->withSession(['crm.site_id' => $other->id]);
        Livewire::test(OperatingContext::class)->assertDontSee($period->label)->assertDontSee('Đang mở')->assertSee('Chưa mở');
    }
}

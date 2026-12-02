<?php

namespace Tests\Feature\Core\Notifications;

use App\Livewire\Notifications\Detail;
use App\Livewire\Notifications\Inbox;
use App\Livewire\Notifications\Preferences;
use App\Models\NotificationInbox;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Notifications\NotificationTestCase;

class NotificationsUiTest extends NotificationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->actor, 'web');
    }

    public function test_inbox_filters_reads_one_and_read_all_uses_previously_rendered_watermark(): void
    {
        $before = $this->businessCounts();
        $this->dispatch('first');
        $first = NotificationInbox::query()->firstOrFail();
        $component = Livewire::test(Inbox::class)->assertSee('Phiếu thử nghiệm')->assertSet('throughSequence', 1);
        $this->dispatch('later');
        $later = NotificationInbox::query()->where('id', '!=', $first->id)->firstOrFail();
        $component->call('readAll')->assertSee('Thông báo mới hơn mốc đang xem vẫn chưa đọc.');
        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNull($later->fresh()->read_at);
        $component->set('read', 'unread')->assertViewHas('listing', fn ($page) => count($page['data']) === 1 && $page['data'][0]['id'] === $later->id);
        $component->call('readOne', $later->id)->assertSee('Đã đánh dấu đã đọc.')->assertViewHas('listing', fn ($page) => $page['data'] === []);
        $component->set('read', 'read')->set('category', 'transfer')->assertViewHas('listing', fn ($page) => $page['data'] === []);
        $component->set('category', 'purchase')->set('siteId', $this->site->id)->assertViewHas('listing', fn ($page) => count($page['data']) === 2);
        $this->assertSame($before, $this->businessCounts());
    }

    public function test_detail_uses_current_source_state_escapes_text_and_changes_only_read_state(): void
    {
        $before = $this->businessCounts();
        $this->resolver->title = 'Nguồn A&B "quoted"';
        $this->resolver->body = 'Nội dung A&B "quoted" <img src=x onerror=alert(1)><b>đậm</b>';
        $this->dispatch();
        $inbox = NotificationInbox::query()->firstOrFail();
        $this->get('/crm/notifications/'.$inbox->id)->assertOk()->assertSee('Nguồn A&B "quoted"')
            ->assertSee('Nội dung A&amp;B &quot;quoted&quot; đậm', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false)->assertDontSee('<b>đậm</b>', false);
        $this->assertNotNull($inbox->fresh()->read_at);
        $this->resolver->actionable = false;
        Livewire::test(Detail::class, ['notification' => $inbox->id])->assertSee('Công việc đã được xử lý');
        $this->assertSame($before, $this->businessCounts());
    }

    public function test_preferences_save_real_rows_without_changing_other_user_or_business_state(): void
    {
        $before = $this->businessCounts();
        $other = $this->newUser();
        Livewire::test(Preferences::class)->assertSet('preferences.purchase', true)
            ->set('preferences.purchase', false)->call('save')->assertHasNoErrors()->assertSee('Đã lưu tùy chọn thông báo.');
        $this->assertDatabaseHas('notification_preferences', ['user_id' => $this->actor->id, 'category' => 'purchase', 'push_enabled' => false]);
        $this->assertDatabaseMissing('notification_preferences', ['user_id' => $other->id, 'category' => 'purchase']);
        $this->assertSame($before, $this->businessCounts());
    }

    public function test_ui_urls_and_direct_components_deny_user_without_notification_site_permission(): void
    {
        $this->dispatch();
        $inbox = NotificationInbox::query()->firstOrFail();
        $other = $this->newUser(false);
        $this->actingAs($other, 'web');
        $this->get('/crm/notifications')->assertForbidden();
        $this->get('/crm/notification-preferences')->assertForbidden();
        $this->get('/crm/notifications/'.$inbox->id)->assertForbidden();
        Livewire::test(Inbox::class)->assertForbidden();
        Livewire::test(Preferences::class)->assertForbidden();
        Livewire::test(Detail::class, ['notification' => $inbox->id])->assertForbidden();
    }

    public function test_previously_open_inbox_and_detail_recheck_source_acl_on_direct_actions(): void
    {
        $this->dispatch();
        $inbox = NotificationInbox::query()->firstOrFail();
        $component = Livewire::test(Inbox::class)->assertSee('Phiếu thử nghiệm');
        $detail = Livewire::test(Detail::class, ['notification' => $inbox->id])->assertSee('Phiếu thử nghiệm');
        $permission = Permission::query()->where('code', 'fixture.notification.view')->firstOrFail();
        $this->role->permissions()->detach($permission);
        $this->get('/crm/notifications/'.$inbox->id)->assertNotFound();
        $detail->call('$refresh')->assertNotFound();
        $component->call('$refresh')->assertViewHas('listing', fn ($page) => $page['data'] === [] && $page['unread_count'] === 0);
        $component->call('readOne', $inbox->id)->assertNotFound();
    }

    public function test_previously_open_preferences_cannot_save_after_notification_permission_removed(): void
    {
        $component = Livewire::test(Preferences::class)->set('preferences.purchase', false);
        $permission = Permission::query()->where('code', 'notifications.view')->firstOrFail();
        $this->role->permissions()->detach($permission);
        $component->call('save')->assertForbidden();
        $this->assertDatabaseMissing('notification_preferences', ['user_id' => $this->actor->id, 'category' => 'purchase', 'push_enabled' => false]);
    }

    private function businessCounts(): array
    {
        return [DB::table('audit_logs')->count(), DB::table('request_results')->count(), DB::table('products')->count(), DB::table('customers')->count()];
    }
}

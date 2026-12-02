<?php

namespace Tests\Feature\Core\Notifications;

use App\Models\NotificationInbox;
use App\Models\Permission;
use Tests\Support\Notifications\NotificationTestCase;

class InboxApiTest extends NotificationTestCase
{
    public function test_api_lists_detail_unread_and_read_all_only_through_a_server_watermark(): void
    {
        $this->dispatch();
        $first = NotificationInbox::query()->firstOrFail();
        $page = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread_count', 1)
            ->assertJsonPath('through_sequence', 1)->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.source.body', 'Nội dung hiện tại')->json();
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertExactJson(['unread_count' => 1]);
        $this->getJson('/api/v1/notifications/'.$first->id)->assertOk()->assertJsonPath('id', $first->id);
        $this->dispatch('later');
        $this->putJson('/api/v1/notifications/read-all', ['through_sequence' => $page['through_sequence'], 'watermark' => $page['watermark']])
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('unread_count', 1);
        $this->assertNotNull($first->fresh()->read_at);
        $later = NotificationInbox::query()->where('id', '!=', $first->id)->firstOrFail();
        $this->assertNull($later->read_at);
        $this->putJson('/api/v1/notifications/'.$first->id.'/read')->assertOk();
        $readAt = $first->fresh()->read_at->format('U.u');
        $this->clock->advance('+1 minute');
        $this->putJson('/api/v1/notifications/'.$first->id.'/read')->assertOk();
        $this->assertSame($readAt, $first->fresh()->read_at->format('U.u'));
        $this->putJson('/api/v1/notifications/read-all', ['through_sequence' => 2, 'watermark' => $page['watermark']])->assertUnprocessable();
    }

    public function test_cursor_is_stable_across_new_events_bound_to_user_and_filters_and_rejects_tampering(): void
    {
        $this->dispatch('one');
        $this->dispatch('two');
        $page = $this->getJson('/api/v1/notifications?per_page=1')->assertOk()->assertJsonCount(1, 'data')->json();
        $this->assertNotNull($page['next_cursor']);
        $this->assertSame(2, $page['data'][0]['recipient_sequence']);
        $this->dispatch('three');
        $cursor = urlencode($page['next_cursor']);
        $this->getJson('/api/v1/notifications?per_page=1&cursor='.$cursor)->assertOk()
            ->assertJsonPath('data.0.recipient_sequence', 1)->assertJsonPath('through_sequence', 2)->assertJsonPath('next_cursor', null);
        $this->getJson('/api/v1/notifications?category=transfer&cursor='.$cursor)->assertUnprocessable();
        $this->getJson('/api/v1/notifications?cursor='.$cursor.'x')->assertUnprocessable();
        $other = $this->newUser();
        $this->authenticateApiDevice($other);
        $this->getJson('/api/v1/notifications?cursor='.$cursor)->assertUnprocessable();
        $this->putJson('/api/v1/notifications/read-all', ['through_sequence' => 2, 'watermark' => $page['watermark']])->assertUnprocessable();
    }

    public function test_other_owner_and_revoked_source_permission_are_denied_in_detail_count_and_read(): void
    {
        $this->dispatch();
        $inbox = NotificationInbox::query()->firstOrFail();
        $other = $this->newUser(false);
        $other->sites()->attach($this->otherSite());
        $this->authenticateApiDevice($other);
        $this->getJson('/api/v1/notifications/'.$inbox->id)->assertNotFound();
        $this->putJson('/api/v1/notifications/'.$inbox->id.'/read')->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 0);
        $this->authenticateApiDevice($this->actor);
        $permission = Permission::query()->where('code', 'fixture.notification.view')->firstOrFail();
        $this->role->permissions()->detach($permission);
        $this->getJson('/api/v1/notifications/'.$inbox->id)->assertNotFound();
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_detail_resolves_current_source_and_never_returns_external_url_or_html(): void
    {
        $this->dispatch();
        $inbox = NotificationInbox::query()->firstOrFail();
        foreach (['https://evil.example/path', '//evil.example/path', '/%2f%2fevil.example/path', '/%5cevil.example'] as $route) {
            $this->resolver->route = $route;
            $this->getJson('/api/v1/notifications/'.$inbox->id)->assertOk()->assertJsonPath('source.route', null)->assertDontSee('<b>');
        }
        $this->resolver->actionable = false;
        $this->resolver->route = '/crm/fixture/source';
        $this->getJson('/api/v1/notifications/'.$inbox->id)->assertOk()->assertJsonPath('source.route', '/crm/fixture/source')->assertJsonPath('resolved_at', $this->clock->now()->format('Y-m-d\TH:i:s.u\Z'));
    }

    public function test_preferences_are_user_scoped_and_reject_unknown_categories(): void
    {
        $this->getJson('/api/v1/me/notification-preferences')->assertOk()->assertJsonPath('preferences.purchase', true);
        $this->putJson('/api/v1/me/notification-preferences', ['preferences' => ['purchase' => false]])->assertOk()->assertJsonPath('preferences.purchase', false);
        $this->putJson('/api/v1/me/notification-preferences', ['preferences' => ['arbitrary' => true]])->assertUnprocessable();
        $other = $this->newUser();
        $this->authenticateApiDevice($other);
        $this->getJson('/api/v1/me/notification-preferences')->assertOk()->assertJsonPath('preferences.purchase', true);
    }

    public function test_user_without_any_notification_site_permission_cannot_list_count_or_change_preferences(): void
    {
        $this->actor->roles()->detach();
        $this->getJson('/api/v1/notifications')->assertForbidden();
        $this->getJson('/api/v1/notifications/unread-count')->assertForbidden();
        $this->getJson('/api/v1/me/notification-preferences')->assertForbidden();
        $this->putJson('/api/v1/me/notification-preferences', ['preferences' => ['purchase' => false]])->assertForbidden();
        $this->assertDatabaseMissing('notification_preferences', ['user_id' => $this->actor->id]);
    }
}

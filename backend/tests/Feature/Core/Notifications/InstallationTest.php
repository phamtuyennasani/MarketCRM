<?php

namespace Tests\Feature\Core\Notifications;

use App\Models\NotificationDelivery;
use App\Models\PushInstallation;
use App\Modules\Identity\AccountAccessRevoker;
use App\Modules\Notifications\Actions\RevokePushInstallation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\Notifications\NotificationTestCase;

class InstallationTest extends NotificationTestCase
{
    public function test_api_registration_uses_authenticated_device_encrypts_fid_and_is_idempotent(): void
    {
        $id = (string) Str::uuid();
        $input = ['platform' => 'ipados', 'permission_status' => 'authorized', 'fid' => 'private-fixture-fid'];
        $created = $this->putJson('/api/v1/me/push-installations/'.$id, [...$input, 'user_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('binding_version', 1)->json();
        $installation = PushInstallation::query()->findOrFail($id);
        $this->assertSame($this->actor->id, $installation->user_id);
        $this->assertSame($this->device->id, $installation->auth_device_id);
        $this->assertNotSame($input['fid'], $installation->getRawOriginal('fid'));
        $this->assertSame($input['fid'], $installation->fid);
        $this->assertNotEmpty($created['binding_secret']);
        $this->assertArrayNotHasKey('fid', $installation->toArray());
        $this->putJson('/api/v1/me/push-installations/'.$id, $input)->assertOk()->assertJsonPath('binding_version', 1)->assertJsonPath('binding_secret', $created['binding_secret']);
        $this->putJson('/api/v1/me/push-installations/'.$id, [...$input, 'fid' => 'new-fixture-fid'])->assertOk()->assertJsonPath('binding_version', 2);
        $this->deleteJson('/api/v1/me/push-installations/'.$id)->assertOk();
        $this->deleteJson('/api/v1/me/push-installations/'.$id)->assertOk();
        $this->assertSame(3, $installation->fresh()->binding_version);
        $this->assertNotNull($installation->fresh()->revoked_at);
    }

    public function test_another_device_cannot_take_over_and_rebind_requires_revoked_link_plus_ownership_secret(): void
    {
        $created = $this->install();
        $this->dispatch();
        $id = $created['installation_id'];
        $other = $this->newUser();
        $otherDevice = $this->authenticateApiDevice($other);
        $input = ['platform' => 'android', 'permission_status' => 'authorized', 'fid' => 'replacement-fid'];
        $this->putJson('/api/v1/me/push-installations/'.$id, [...$input, 'binding_secret' => $created['binding_secret']])->assertForbidden();
        $this->deleteJson('/api/v1/me/push-installations/'.$id)->assertForbidden();
        app(RevokePushInstallation::class)->revoke($this->actor, $this->device, $id);
        $this->putJson('/api/v1/me/push-installations/'.$id, $input)->assertForbidden();
        $rebound = $this->putJson('/api/v1/me/push-installations/'.$id, [...$input, 'binding_secret' => $created['binding_secret']])->assertOk()->assertJsonPath('binding_version', 3)->json();
        $this->assertNotSame($created['binding_secret'], $rebound['binding_secret']);
        $this->putJson('/api/v1/me/push-installations/'.$id, $input)->assertOk()->assertJsonPath('binding_secret', $rebound['binding_secret']);
        $installation = PushInstallation::query()->findOrFail($id);
        $this->assertSame($other->id, $installation->user_id);
        $this->assertSame($otherDevice->id, $installation->auth_device_id);
        $this->assertSame('CANCELLED', NotificationDelivery::query()->firstOrFail()->status);
    }

    public function test_duplicate_fid_cannot_override_another_installation(): void
    {
        $created = $this->install();
        $existing = PushInstallation::query()->findOrFail($created['installation_id']);
        $this->putJson('/api/v1/me/push-installations/'.Str::uuid(), ['platform' => 'ios', 'permission_status' => 'authorized', 'fid' => $existing->fid])->assertUnprocessable();
        $this->assertSame(1, PushInstallation::query()->where('user_id', $this->actor->id)->count());
    }

    public function test_device_logout_and_account_revocation_are_atomic_with_installation_revocation(): void
    {
        $created = $this->install();
        $this->dispatch();
        try {
            DB::transaction(function (): void {
                app(AccountAccessRevoker::class)->account($this->actor);
                throw new RuntimeException('identity rollback');
            });
        } catch (RuntimeException) {
        }
        $this->assertNull(PushInstallation::query()->findOrFail($created['installation_id'])->revoked_at);
        $this->assertNull($this->device->fresh()->revoked_at);
        $this->assertSame('PENDING', NotificationDelivery::query()->firstOrFail()->status);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertNotNull(PushInstallation::query()->findOrFail($created['installation_id'])->revoked_at);
        $this->assertSame('CANCELLED', NotificationDelivery::query()->firstOrFail()->status);
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
    }
}

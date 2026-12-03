<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Identity;

use App\Models\AuthDevice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\Notifications\FrozenClock;
use Tests\TestCase;

final class OfflineReadGrantTest extends TestCase
{
    use AuthenticatesApiDevice;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-03T01:02:03.456789Z'));
        $this->app->instance(Clock::class, $this->clock);
        config(['crm.offline_read_ttl_minutes' => 480]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_login_and_authenticated_me_issue_bounded_server_lease_without_trusting_client_clock(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $user->sites()->attach($site);
        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password',
            'device_name' => 'iPad offline lease', 'platform' => 'ipados', 'offline_read_until' => '2099-01-01T00:00:00Z'])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('server_time', '2026-12-03T01:02:03.456789Z')
            ->assertJsonPath('offline_read_until', '2026-12-03T09:02:03.456789Z');
        $this->clock->advance('+1 hour');
        $this->withToken($login->json('access_token'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.id', $user->id)->assertJsonPath('device.id', $login->json('device.id'))
            ->assertJsonPath('sites.0.id', $site->id)
            ->assertJsonPath('server_time', '2026-12-03T02:02:03.456789Z')
            ->assertJsonPath('offline_read_until', '2026-12-03T10:02:03.456789Z')
            ->assertJsonMissingPath('access_token')->assertJsonMissingPath('device.token_id');
        $this->assertSame(1, AuthDevice::count());
        $this->assertSame(1, $user->tokens()->count());
    }

    #[DataProvider('expiryCaps')]
    public function test_lease_never_outlives_persisted_device_or_token_expiry(string $bound): void
    {
        $user = User::factory()->create();
        $device = $this->authenticateApiDevice($user);
        if ($bound === 'device') {
            $device->forceFill(['expires_at' => '2026-12-03 01:12:03.456789'])->save();
        } else {
            DB::table('personal_access_tokens')->where('id', $device->token_id)->update(['expires_at' => '2026-12-03 01:12:03']);
        }
        $this->app['auth']->forgetGuards();
        $expected = $bound === 'device' ? '2026-12-03T01:12:03.456789Z' : '2026-12-03T01:12:03.000000Z';
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('offline_read_until', $expected);
        $this->clock->advance('+11 minutes');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonMissingPath('offline_read_until');
    }

    /** @return array<string,array{string}> */
    public static function expiryCaps(): array
    {
        return ['device' => ['device'], 'PAT second precision' => ['token']];
    }

    public function test_zero_ttl_disables_offline_read_without_disabling_online_authentication(): void
    {
        config(['crm.offline_read_ttl_minutes' => 0]);
        $this->authenticateApiDevice(User::factory()->create());
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('offline_read_until', '2026-12-03T01:02:03.456789Z');
    }

    public function test_refresh_uses_current_assignment_and_permissions_instead_of_loaded_relations(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['code' => 'stock.view']));
        $user->roles()->attach($role);
        $user->sites()->attach($site);
        $user->load('roles.permissions', 'sites');
        $this->authenticateApiDevice($user);
        $first = $this->getJson('/api/v1/me')->assertOk();
        $this->assertSame(['stock.view'], $first->json('permissions.sites.'.$site->id));
        $this->assertArrayNotHasKey($other->id, $first->json('permissions.sites'));
        $role->permissions()->detach();
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('permissions.sites.'.$site->id, []);
        $user->sites()->detach($site);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('sites', [])->assertJsonPath('permissions.sites', []);
    }

    public function test_revoked_device_cannot_renew_offline_lease(): void
    {
        $device = $this->authenticateApiDevice(User::factory()->create());
        $this->getJson('/api/v1/me')->assertOk();
        $device->forceFill(['revoked_at' => $this->clock->now()])->save();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonMissingPath('offline_read_until');
    }

    public function test_invalid_server_ttl_rolls_back_login_instead_of_issuing_an_unbounded_grant(): void
    {
        config(['crm.offline_read_ttl_minutes' => 1441]);
        $user = User::factory()->create();
        $this->withoutExceptionHandling();
        $this->expectException(LogicException::class);
        try {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password',
                'device_name' => 'Invalid lease config', 'platform' => 'android']);
        } finally {
            $this->assertDatabaseCount('auth_devices', 0);
            $this->assertDatabaseCount('personal_access_tokens', 0);
        }
    }
}

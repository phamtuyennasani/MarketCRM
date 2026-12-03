<?php

namespace Tests\Feature\Core\Identity;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\AuthDevice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AuthenticatesApiDevice;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use AuthenticatesApiDevice;

    public function test_username_login_requires_no_email_and_returns_the_account_username(): void
    {
        $user = User::factory()->create(['username' => 'nhanvien.01']);
        $response = $this->postJson('/api/v1/auth/login', $this->usernameCredentials($user))
            ->assertCreated()->assertJsonPath('user.id', $user->id)->assertJsonPath('user.username', 'nhanvien.01');
        $this->withToken($response->json('access_token'))->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('data.username', 'nhanvien.01');
        $this->assertDatabaseCount('auth_devices', 1);
    }

    public function test_username_login_normalizes_case_and_whitespace_and_preserves_generic_failures(): void
    {
        $user = User::factory()->create(['username' => 'quanly.01']);
        $this->postJson('/api/v1/auth/login', [...$this->usernameCredentials($user), 'username' => ' QUANLY.01 '])
            ->assertCreated()->assertJsonPath('user.id', $user->id);
        $incorrect = $this->postJson('/api/v1/auth/login', [...$this->usernameCredentials($user), 'password' => 'incorrect'])
            ->assertUnprocessable()->assertJsonValidationErrors('username', 'details.errors');
        $missing = $this->postJson('/api/v1/auth/login', [...$this->usernameCredentials($user), 'username' => 'unknown.username'])
            ->assertUnprocessable()->assertJsonValidationErrors('username', 'details.errors');
        $user->forceFill(['is_active' => false])->save();
        $inactive = $this->postJson('/api/v1/auth/login', $this->usernameCredentials($user))
            ->assertUnprocessable()->assertJsonValidationErrors('username', 'details.errors');
        $this->assertSame($incorrect->json('details.errors.username'), $missing->json('details.errors.username'));
        $this->assertSame($incorrect->json('details.errors.username'), $inactive->json('details.errors.username'));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_username_login_validates_identifier_type_and_rejects_ambiguous_identifiers(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', [...$this->usernameCredentials($user), 'username' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors('username', 'details.errors');
        $this->postJson('/api/v1/auth/login', [...$this->usernameCredentials($user), 'email' => $user->email])
            ->assertUnprocessable()->assertJsonValidationErrors(['username', 'email'], 'details.errors');
        $this->assertDatabaseCount('auth_devices', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_username_login_rejects_two_factor_accounts_and_throttles_canonical_variants(): void
    {
        $user = User::factory()->withTwoFactor()->create(['username' => 'api.twofactor']);
        $this->postJson('/api/v1/auth/login', $this->usernameCredentials($user))->assertUnprocessable();
        $this->assertDatabaseCount('auth_devices', 0);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', [...$this->usernameCredentials($user), 'username' => ' API.TWOFACTOR ', 'password' => 'wrong'])
                ->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', $this->usernameCredentials($user))->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_login_issues_server_device_and_real_bearer_token_with_allowlisted_data(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $user->sites()->attach($site);
        $response = $this->postJson('/api/v1/auth/login', $this->credentials($user))->assertCreated();
        $device = AuthDevice::query()->sole();
        $this->assertTrue(Str::isUuid($response->json('device.id')));
        $this->assertSame($device->id, $response->json('device.id'));
        $this->assertSame($user->id, $device->user_id);
        $this->assertNotNull($device->token_id);
        $this->assertSame('Bearer', $response->json('token_type'));
        $this->assertSame([$site->id], array_column($response->json('sites'), 'id'));
        $this->assertNotContains($other->id, array_column($response->json('sites'), 'id'));
        $this->assertArrayNotHasKey('password', $response->json('user'));
        $this->assertArrayNotHasKey('token_id', $response->json('device'));
        $this->withToken($response->json('access_token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    public function test_incorrect_or_inactive_login_is_generic_and_never_issues_device(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', [...$this->credentials($user), 'password' => 'incorrect'])->assertUnprocessable();
        $user->forceFill(['is_active' => false])->save();
        $this->postJson('/api/v1/auth/login', $this->credentials($user))->assertUnprocessable();
        $this->assertDatabaseCount('auth_devices', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_throttles_repeated_guesses(): void
    {
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [...$this->credentials($user), 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', $this->credentials($user))->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_api_login_rejects_array_email_with_validation_instead_of_server_error(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => ['invalid'], 'password' => 'password', 'device_name' => 'iPad', 'platform' => 'ipados'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonValidationErrors('email', 'details.errors');
        $this->assertDatabaseCount('auth_devices', 0);
    }

    public function test_web_login_rejects_array_email_with_validation_instead_of_server_error(): void
    {
        $this->postJson('/login', ['email' => ['invalid'], 'password' => 'password'])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonValidationErrors('username', 'details.errors');
        $this->assertGuest();
    }

    public function test_cookie_or_transient_sanctum_authentication_cannot_bypass_device_binding(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_token_without_device_or_with_another_owner_is_denied(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Unbound');
        $this->withToken($token->plainTextToken)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        AuthDevice::factory()->create(['user_id' => User::factory()->create()->id, 'token_id' => $token->accessToken->id]);
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_revoked_expired_and_mismatched_devices_are_denied(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticateApiDevice($user);
        $this->getJson('/api/v1/me', ['X-Device-ID' => (string) Str::uuid()])->assertUnauthorized();
        $device->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $device->forceFill(['expires_at' => now()->addDay(), 'revoked_at' => now()])->save();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_device_and_preserves_another_device(): void
    {
        $user = User::factory()->create();
        $first = $this->authenticateApiDevice($user);
        $firstHeader = $this->defaultHeaders['Authorization'];
        $second = $this->authenticateApiDevice($user);
        $secondHeader = $this->defaultHeaders['Authorization'];
        $this->withHeader('Authorization', $firstHeader);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertNull($first->fresh()->token_id);
        $this->assertNull($second->fresh()->revoked_at);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', $secondHeader)->getJson('/api/v1/me')->assertOk();
    }

    public function test_direct_revoke_route_does_not_accept_another_users_device_id(): void
    {
        $this->authenticateApiDevice(User::factory()->create());
        $other = AuthDevice::factory()->create();
        $this->deleteJson('/api/v1/auth/devices/'.$other->id)->assertNotFound();
        $this->assertNull($other->fresh()->revoked_at);
    }

    public function test_deactivation_revokes_all_tokens_devices_and_web_sessions(): void
    {
        $user = User::factory()->create();
        $first = $this->authenticateApiDevice($user);
        $second = $this->authenticateApiDevice($user);
        $this->webSession($user);
        $user->forceFill(['is_active' => false])->save();
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertSame(0, $user->tokens()->count());
        foreach ([$first, $second] as $device) {
            $this->assertNotNull($device->fresh()->revoked_at);
            $this->assertNull($device->fresh()->token_id);
        }
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->actingAs($user)->get('/crm/dashboard')->assertForbidden();
    }

    public function test_raw_account_lock_is_detected_by_api_middleware_and_revokes_access(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticateApiDevice($user);
        DB::table('users')->where('id', $user->id)->update(['is_active' => false]);
        $this->getJson('/api/v1/me')->assertForbidden();
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_password_reset_revokes_existing_api_devices_and_sessions(): void
    {
        $user = User::factory()->create();
        $device = $this->authenticateApiDevice($user);
        $this->webSession($user);
        app(ResetUserPassword::class)->reset($user, ['password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345']);
        $this->assertTrue(Hash::check('New-password-12345', $user->fresh()->password));
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_sites_and_permissions_are_filtered_to_current_active_assignments(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::factory()->create(['code' => 'sales.create']));
        $user->roles()->attach($role);
        $user->sites()->attach($site);
        $this->authenticateApiDevice($user);
        $this->getJson('/api/v1/sites')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $site->id);
        $response = $this->getJson('/api/v1/me/permissions')->assertOk();
        $this->assertSame(['sales.create'], $response->json('data.sites.'.$site->id));
        $this->assertArrayNotHasKey($other->id, $response->json('data.sites'));
        $role->permissions()->detach();
        $this->assertSame([], $this->getJson('/api/v1/me/permissions')->assertOk()->json('data.sites.'.$site->id));
    }

    private function credentials(User $user): array
    {
        return ['email' => $user->email, 'password' => 'password', 'device_name' => 'iPad của điểm', 'platform' => 'ipados'];
    }

    private function usernameCredentials(User $user): array
    {
        return ['username' => $user->username, 'password' => 'password', 'device_name' => 'iPad của điểm', 'platform' => 'ipados'];
    }

    private function webSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'payload' => base64_encode(serialize([])), 'last_activity' => time()]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuthDevice;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class InertiaAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    public function test_guests_receive_auth_pages_and_html_redirects_while_office_api_stays_json(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login', false));
        $this->get('/forgot-password')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword', false));
        $this->get('/reset-password/example-token?email=admin%40example.test')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ResetPassword', false)
                ->where('token', 'example-token')->where('email', 'admin@example.test'));
        $this->get('/api/office/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_login_normalizes_username_uses_web_session_and_logout_clears_it(): void
    {
        $user = User::factory()->create(['username' => 'office.admin', 'password' => 'Valid-password-12345']);

        $this->post('/login', ['username' => ' OFFICE.ADMIN ', 'password' => 'Valid-password-12345', 'remember' => true])
            ->assertRedirect('/')->assertSessionHasNoErrors()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame(0, AuthDevice::query()->count());
        $this->assertSame(0, $user->tokens()->count());
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Welcome', false)
            ->where('user.name', $user->name)->where('user.username', 'office.admin')->missing('user.password'));
        $this->get('/login')->assertRedirect('/');
        $this->get('/forgot-password')->assertRedirect('/');
        $this->get('/api/v1/me')->assertUnauthorized();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('web');
        $this->get('/api/office/v1/auth/me')->assertUnauthorized();
    }

    public function test_invalid_locked_and_two_factor_logins_share_the_generic_error(): void
    {
        $active = User::factory()->create(['username' => 'valid.user']);
        $locked = User::factory()->create(['username' => 'locked.user', 'is_active' => false]);
        $twoFactor = User::factory()->create(['username' => 'two.factor']);
        $twoFactor->forceFill(['two_factor_secret' => 'enabled', 'two_factor_confirmed_at' => now()])->save();

        $expected = 'Tên đăng nhập hoặc mật khẩu không hợp lệ.';
        foreach ([[$active->username, 'incorrect'], [$locked->username, 'password'], [$twoFactor->username, 'password'], ['missing.user', 'password']] as [$username, $password]) {
            $this->from('/login')->post('/login', compact('username', 'password'))->assertRedirect('/login')
                ->assertSessionHasErrors(['username' => $expected])->assertHeader('Cache-Control', 'no-store, private');
            $this->assertGuest('web');
        }

        $this->from('/login')->post('/login', ['username' => ['invalid'], 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->from('/login')->post('/login', ['email' => $active->email, 'password' => 'password'])
            ->assertSessionHasErrors('username');
        $this->assertSame(0, AuthDevice::query()->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_web_login_throttles_canonical_username_variants(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/login')->post('/login', ['username' => $attempt % 2 ? ' THROTTLE.USER ' : 'throttle.user', 'password' => 'wrong'])
                ->assertSessionHasErrors('username');
        }

        $this->from('https://outside.example/collect')->post('/login', ['username' => 'ThRoTtLe.UsEr', 'password' => 'wrong'])
            ->assertRedirect('/login')->assertSessionHasErrors('auth')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertGuest('web');
    }

    public function test_web_auth_posts_reject_missing_csrf_tokens_with_real_middleware(): void
    {
        // Keep the guarded test connection, but disable Laravel's environment
        // shortcut so the real request-forgery middleware checks these posts.
        $environment = $this->app['env'];
        $this->app['env'] = 'browser';
        try {
            foreach (['/login', '/forgot-password', '/reset-password'] as $path) {
                $this->withSession(['_token' => 'known-csrf-token'])->from('/login')->post($path, [])
                    ->assertRedirect('/login')->assertSessionHasErrors('auth')->assertHeader('Cache-Control', 'no-store, private');
            }
            $this->assertGuest('web');
            Notification::assertNothingSent();
        } finally {
            $this->app['env'] = $environment;
        }
    }

    public function test_forgot_password_sends_real_broker_notification_and_hides_account_existence(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.test']);
        $locked = User::factory()->create(['email' => 'locked@example.test', 'is_active' => false]);

        $this->from('/forgot-password')->post('/forgot-password', ['email' => ' ADMIN@EXAMPLE.TEST '])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status');
        $status = session('status');
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $this->assertTrue(Password::tokenExists($user, $notification->token));
            $message = $notification->toMail($user);
            $this->assertStringContainsString('/reset-password/'.$notification->token, $message->actionUrl);
            $this->assertStringContainsString('email=admin%40example.test', $message->actionUrl);

            return true;
        });

        foreach (['missing@example.test', $locked->email, $user->email] as $email) {
            $this->from('/forgot-password')->post('/forgot-password', compact('email'))->assertRedirect('/forgot-password')
                ->assertSessionHasNoErrors()->assertSessionHas('status', $status);
        }
        Notification::assertNotSentTo($locked, ResetPassword::class);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->assertGuest('web');
    }

    public function test_forgot_password_validates_email_and_throttles_bulk_requests(): void
    {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => ['invalid']])->assertSessionHasErrors('email');
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->from('/forgot-password')->post('/forgot-password', ['email' => "missing{$attempt}@example.test"])
                ->assertSessionHasNoErrors();
        }
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'another@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasErrors('auth')->assertHeader('Cache-Control', 'no-store, private');
        Notification::assertNothingSent();
    }

    public function test_mail_failure_keeps_the_same_neutral_response_and_does_not_log_private_details(): void
    {
        Log::spy();
        Password::shouldReceive('sendResetLink')->once()
            ->with(['email' => 'admin@example.test', 'is_active' => true])
            ->andThrow(new TransportException('Private transport message with reset token and email'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'admin@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status): bool => str_starts_with($status, 'Nếu email khớp với tài khoản đang hoạt động,'));
        Log::shouldHaveReceived('warning')->once()->with('Password reset mail transport failed.', ['exception_type' => TransportException::class]);
        Notification::assertNothingSent();
    }

    public function test_password_reset_changes_password_consumes_token_and_revokes_old_access_without_login(): void
    {
        $user = User::factory()->create(['password' => 'Old-password-12345']);
        $token = Password::createToken($user);
        $personalToken = $user->createToken('Existing mobile access')->accessToken;
        $device = AuthDevice::query()->create([
            'user_id' => $user->id, 'name' => 'Existing device', 'platform' => 'android',
            'token_id' => $personalToken->id, 'last_seen_at' => now(),
        ]);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        Event::fake([PasswordReset::class]);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345',
        ])->assertRedirect('/login')->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertTrue(Hash::check('New-password-12345', $user->fresh()->password));
        $this->assertFalse(Password::tokenExists($user, $token));
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertGuest('web');
        Event::assertDispatched(PasswordReset::class);

        $this->from('/reset-password/'.$token)->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'Another-password-12345', 'password_confirmation' => 'Another-password-12345',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('New-password-12345', $user->fresh()->password));
    }

    public function test_reset_rejects_expired_tokens_locked_accounts_and_mismatched_passwords(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'Valid-password-12345', 'password_confirmation' => 'Does-not-match-12345'];

        $this->from('/reset-password/'.$token)->post('/reset-password', $payload)->assertSessionHasErrors('password');
        $this->assertTrue(Password::tokenExists($user, $token));
        $payload['password_confirmation'] = $payload['password'];
        DB::table('password_reset_tokens')->where('email', $user->email)->update(['created_at' => now()->subMinutes(61)]);
        $this->from('/reset-password/'.$token)->post('/reset-password', $payload)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $token = Password::createToken($user);
        $user->forceFill(['is_active' => false])->save();
        $this->from('/reset-password/'.$token)->post('/reset-password', [...$payload, 'token' => $token])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertGuest('web');
    }
}

<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_guests_are_redirected_to_login_and_login_page_loads(): void
    {
        $this->get('/crm/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('name="username"', false)->assertSee('name="password"', false);
    }

    public function test_public_registration_is_unavailable_for_both_get_and_post(): void
    {
        $before = User::count();

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Uninvited user',
            'email' => 'uninvited@example.test',
            'password' => 'a-secure-password',
            'password_confirmation' => 'a-secure-password',
        ])->assertNotFound();

        $this->assertSame($before, User::count());
        $this->assertGuest();
    }

    public function test_active_user_can_login_open_dashboard_and_logout(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/crm/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->get('/crm/dashboard')->assertOk()->assertSee('dashboard-shell', false);
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/crm/dashboard')->assertRedirect('/login');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => false])->save();

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_username_login_is_case_insensitive_and_trims_surrounding_spaces(): void
    {
        $user = User::factory()->create(['username' => 'warehouse.manager', 'email' => 'contact@example.test']);

        $this->post('/login', ['username' => '  WAREHOUSE.Manager  ', 'password' => 'password'])
            ->assertSessionHasNoErrors()->assertRedirect('/crm/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_legacy_email_login_remains_available_to_existing_callers(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasNoErrors()->assertRedirect('/crm/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_username_must_be_a_string(): void
    {
        $this->post('/login', ['username' => ['warehouse.manager'], 'password' => 'password'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_a_previously_authenticated_user_is_blocked_after_account_is_disabled(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get('/crm/dashboard')->assertForbidden();

        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected_without_authenticating(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['username' => $user->username, 'password' => 'incorrect-password'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_login_rate_limit_blocks_repeated_failures(): void
    {
        $user = User::factory()->create();
        $credentials = ['username' => $user->username, 'password' => 'incorrect-password'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', $credentials)->assertSessionHasErrors('username');
        }

        $this->post('/login', $credentials)->assertStatus(429);
        $this->assertGuest();
    }

    public function test_case_and_whitespace_variants_share_the_same_login_rate_limit(): void
    {
        $user = User::factory()->create(['username' => 'login.throttle']);

        foreach (['login.throttle', 'LOGIN.THROTTLE', ' login.throttle ', 'Login.Throttle', ' LOGIN.THROTTLE '] as $username) {
            $this->post('/login', ['username' => $username, 'password' => 'incorrect-password'])
                ->assertSessionHasErrors('username');
        }

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_authenticated_user_can_change_password_through_livewire(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'new-secure-password')
            ->set('password_confirmation', 'new-secure-password')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_change_requires_correct_current_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.security')
            ->set('current_password', 'incorrect-password')
            ->set('password', 'new-secure-password')
            ->set('password_confirmation', 'new-secure-password')
            ->call('updatePassword')
            ->assertHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}

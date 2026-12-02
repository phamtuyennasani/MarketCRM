<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_and_login_page_loads(): void
    {
        $this->get('/crm/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('name="email"', false)->assertSee('name="password"', false);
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

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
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

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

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

        $this->post('/login', ['email' => $user->email, 'password' => 'incorrect-password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_rate_limit_blocks_repeated_failures(): void
    {
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'incorrect-password'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', $credentials)->assertSessionHasErrors('email');
        }

        $this->post('/login', $credentials)->assertStatus(429);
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

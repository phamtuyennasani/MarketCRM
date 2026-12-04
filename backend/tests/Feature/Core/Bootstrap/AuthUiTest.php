<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthUiTest extends TestCase
{
    public function test_reset_form_retains_broker_context_after_validation_then_resets_the_password(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
        $this->get($url)->assertOk()->assertSee(route('password.update'), false)
            ->assertSee('name="token" value="'.$token.'"', false)->assertSee($user->email);
        $input = ['token' => $token, 'email' => $user->email, 'password' => 'new-safe-password-12345'];
        $this->from($url)->post(route('password.update'), [...$input, 'password_confirmation' => 'different-password'])
            ->assertRedirect($url)->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
        $this->post(route('password.update'), [...$input, 'password_confirmation' => $input['password']])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($input['password'], $user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
    }

    public function test_security_still_requires_password_confirmation_and_supports_the_json_status_endpoint(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->getJson('/user/confirmed-password-status')->assertOk()->assertJsonPath('confirmed', false);
        $this->get(route('password.confirm'))->assertOk()->assertSee(route('password.confirm.store'), false);
        $this->post(route('password.confirm.store'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('security.edit'));
        $this->getJson('/user/confirmed-password-status')->assertOk()->assertJsonPath('confirmed', true);
        $this->get(route('security.edit'))->assertOk();
        $this->assertFalse(Features::canManageTwoFactorAuthentication());
        $this->assertFalse(Features::canManagePasskeys());
        $this->assertFalse(Features::enabled(Features::registration()));
        $this->assertFalse(Features::enabled(Features::emailVerification()));
    }

    public function test_error_responses_render_without_build_assets_or_livewire(): void
    {
        config(['app.debug' => false]);
        foreach ([403, 404, 500, 503] as $status) {
            Route::get('/__test/error/'.$status, fn () => abort($status));
            $this->get('/__test/error/'.$status)->assertStatus($status)
                ->assertSee('data-error-page="'.$status.'"', false)
                ->assertDontSee('/build/')->assertDontSee('livewire.js');
        }
    }
}

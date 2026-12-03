<?php

namespace Tests\Browser\Core;

use App\Models\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
#[Group('crm-username')]
class UsernameLoginTest extends DuskTestCase
{
    protected function setUp(): void
    {
        static::closeAll();
        parent::setUp();
    }

    public function test_username_password_login_opens_crm_and_logout_closes_the_session(): void
    {
        $user = User::factory()->create(['username' => 'warehouse.operator', 'email' => 'different-address@example.test']);

        $this->browse(function (Browser $browser) use ($user): void {
            $this->openLogin($browser);
            $this->enterCredentials($browser, $user->username, 'password');
            $this->nativeClick($browser, '@login-button');
            $browser->waitForLocation('/crm/dashboard')->waitFor('@dashboard-shell')->waitForLivewireToLoad()
                ->assertSee($user->name)->screenshot('username-login-dashboard');
            $this->nativeClick($browser, '@account-menu');
            $browser->waitFor('@logout-button');
            $this->nativeClick($browser, '@logout-button');
            $browser->waitForLocation('/login')->visit('/crm/dashboard')->waitForLocation('/login')
                ->assertPresent('input[name="username"]')->assertMissing('@account-menu');
        });
    }

    public function test_wrong_password_returns_an_error_and_keeps_the_user_logged_out(): void
    {
        $user = User::factory()->create(['username' => 'wrong-password.operator']);

        $this->browse(function (Browser $browser) use ($user): void {
            $this->openLogin($browser);
            $this->enterCredentials($browser, $user->username, 'incorrect-password');
            $browser->waitForReload(fn (Browser $page) => $this->nativeClick($page, '@login-button'))
                ->waitFor('input[name="username"]')->assertPathIs('/login')->assertSee(__('auth.failed'))
                ->assertInputValue('username', $user->username);
            $browser->visit('/crm/dashboard')->waitForLocation('/login')->assertMissing('@account-menu');
        });
    }

    public function test_disabled_account_cannot_log_in_with_its_username_and_correct_password(): void
    {
        $user = User::factory()->create(['username' => 'disabled.operator', 'is_active' => false]);

        $this->browse(function (Browser $browser) use ($user): void {
            $this->openLogin($browser);
            $this->enterCredentials($browser, $user->username, 'password');
            $browser->waitForReload(fn (Browser $page) => $this->nativeClick($page, '@login-button'))
                ->waitFor('input[name="username"]')->assertPathIs('/login')->assertSee(__('auth.failed'));
            $browser->visit('/crm/dashboard')->waitForLocation('/login')->assertMissing('@account-menu');
        });
    }

    private function openLogin(Browser $browser): void
    {
        $browser->resize(1280, 900)->visit('/login')->waitFor('input[name="username"]')->waitForLivewireToLoad()
            ->assertAttribute('input[name="username"]', 'type', 'text')
            ->assertAttribute('input[name="username"]', 'autocomplete', 'username')
            ->assertMissing('input[name="email"]');
        $this->nativeActionReady($browser);
    }

    private function enterCredentials(Browser $browser, string $username, string $password): void
    {
        $this->nativeReplaceText($browser, 'input[name="username"]', $username);
        $this->nativeReplaceText($browser, 'input[name="password"]', $password);
    }
}

<?php

namespace Tests\Browser\Core;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\DuskTestCase;

#[Group('crm-core')]
class BootstrapTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_user_can_login_view_crm_and_logout_on_desktop_and_tablet(): void
    {
        $user = User::factory()->create(['name' => 'Nhân viên thử', 'email' => 'browser@example.test']);

        $this->browse(function (Browser $browser) use ($user): void {
            $browser->resize(1280, 800)
                ->visit('/login')->type('email', $user->email)->type('password', 'password')
                ->press('@login-button')->waitForLocation('/crm/dashboard')
                ->assertPresent('@dashboard-shell')->assertSee('MarketCRM')
                ->assertSee('Chưa có dữ liệu')->screenshot('B01-desktop')
                ->resize(768, 1024)->assertPresent('@dashboard-shell')
                ->screenshot('B01-tablet');

            $browser->resize(1280, 800)->click('@account-menu')->press('@logout-button')
                ->waitForLocation('/login')->visit('/crm/dashboard')->assertPathIs('/login');
        });
    }
}

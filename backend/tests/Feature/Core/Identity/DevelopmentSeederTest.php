<?php

namespace Tests\Feature\Core\Identity;

use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DevelopmentSeeder;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class DevelopmentSeederTest extends TestCase
{
    public function test_development_seed_requires_explicit_password_before_writing_accounts(): void
    {
        config(['crm.development_password' => '']);
        try {
            $this->seed(DevelopmentSeeder::class);
            $this->fail('A development password is mandatory.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('CRM_DEVELOPMENT_PASSWORD', $exception->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('sites', 0);
    }

    public function test_seed_is_repeatable_and_assigns_manager_four_sites_and_each_staff_only_one(): void
    {
        config(['crm.development_password' => 'Fixture-password-12345']);
        $this->seed(DevelopmentSeeder::class);
        Product::query()->where('code', 'DEMO_CA_CHUA')->update(['name' => 'Tên được sửa sau khi seed', 'is_active' => false]);
        $this->seed(DevelopmentSeeder::class);
        $this->assertDatabaseCount('sites', 4);
        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('products', 2);
        $this->assertDatabaseCount('suppliers', 1);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('reasons', 2);
        $this->assertDatabaseHas('products', ['code' => 'DEMO_CA_CHUA', 'name' => 'Tên được sửa sau khi seed', 'is_active' => false]);
        $manager = User::query()->where('email', 'manager@marketcrm.test')->sole();
        $this->assertSame('manager', $manager->username);
        $this->assertTrue(Hash::check('Fixture-password-12345', $manager->password));
        $this->assertCount(4, $manager->sites()->get());
        $this->assertSame(['manager'], $manager->roles()->pluck('code')->all());
        foreach (User::query()->where('id', '!=', $manager->id)->get() as $user) {
            $this->assertCount(1, $user->sites()->get());
            $this->assertSame(explode('@', $user->email, 2)[0], $user->username);
        }
        $this->assertSame(4, Site::query()->where('opening_status', 'NOT_READY')->whereNull('ready_at')->count());
    }

    public function test_development_seed_refuses_production_even_if_password_is_configured(): void
    {
        config(['crm.development_password' => 'Fixture-password-12345']);
        $this->app->instance('env', 'production');
        $this->expectException(LogicException::class);
        app(DevelopmentSeeder::class)->run();
    }
}

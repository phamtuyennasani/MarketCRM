<?php

namespace Tests\Feature\Core\Shifts;

use App\Models\BusinessPeriod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\UsesCommittedTransferDatabase;

abstract class ShiftsTestCase extends TestCase
{
    use AuthenticatesApiDevice;
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    /** @param list<string> $permissions @param list<Site> $sites */
    protected function actor(array $permissions = ['periods.manage', 'shifts.view', 'shifts.open'], array $sites = []): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        foreach ($permissions as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => ! in_array($code, ['periods.manage', 'identity.manage'], true)]);
            $role->permissions()->attach($permission);
        }
        $user->roles()->attach($role);
        $user->sites()->attach(array_map(fn (Site $site) => $site->id, $sites));

        return $user;
    }

    protected function readySite(): Site
    {
        return Site::factory()->create(['is_active' => true, 'opening_status' => 'READY_TO_OPERATE', 'ready_at' => now()]);
    }

    protected function period(User $actor, string $date = '2026-12-02', bool $activate = true): BusinessPeriod
    {
        $result = app(CreateBusinessPeriod::class)->handle($actor, 'create-'.$date, ['start_date' => $date, 'end_date' => (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')]);
        if ($activate) {
            app(ActivateBusinessPeriod::class)->handle($actor, 'activate-'.$date, ['business_period_id' => $result['document_id'], 'version' => 1]);
        }

        return BusinessPeriod::query()->findOrFail($result['document_id']);
    }
}

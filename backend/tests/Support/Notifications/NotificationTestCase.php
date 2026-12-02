<?php

namespace Tests\Support\Notifications;

use App\Models\AuthDevice;
use App\Models\NotificationEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\AuthenticatesApiDevice;

/** Committed fixtures: provider calls must have transactionLevel zero. */
abstract class NotificationTestCase extends TestCase
{
    use AuthenticatesApiDevice;

    protected FrozenClock $clock;

    protected FakePushGateway $gateway;

    protected FixtureResolver $resolver;

    protected User $actor;

    protected Site $site;

    protected Role $role;

    protected AuthDevice $device;

    protected array $userIds = [];

    protected array $eventIds = [];

    protected array $additionalSites = [];

    protected string $runId;

    protected function setUp(): void
    {
        parent::setUp();
        app(TestDatabaseGuard::class)->assertSafe();
        if (DB::transactionLevel() !== 0 || Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Notification tests need committed, migrated MySQL fixtures.');
        }
        $this->runId = str_replace('-', '', (string) Str::uuid());
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-02T00:00:00.123456Z'));
        $this->app->instance(Clock::class, $this->clock);
        $this->gateway = new FakePushGateway;
        $this->app->instance(PushGateway::class, $this->gateway);
        $registry = new SourceRegistry;
        $this->resolver = new FixtureResolver;
        $registry->register('fixture.notification', $this->resolver);
        $this->app->instance(SourceRegistry::class, $registry);
        $this->site = Site::query()->create(['code' => 'NT-'.substr($this->runId, 0, 20), 'name' => 'Điểm thử thông báo']);
        $this->role = Role::query()->create(['code' => 'nt-'.$this->runId, 'name' => 'Vai trò thử thông báo']);
        foreach (['notifications.view', 'fixture.notification.view'] as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => true]);
            $this->role->permissions()->attach($permission);
        }
        $this->actor = $this->newUser();
        $this->device = $this->authenticateApiDevice($this->actor);
        $this->resolver->recipients = [$this->actor->id];
    }

    protected function tearDown(): void
    {
        try {
            app(TestDatabaseGuard::class)->assertSafe();
            if ($this->userIds !== []) {
                $inboxIds = DB::table('notification_inbox')->whereIn('user_id', $this->userIds)->pluck('id');
                DB::table('notification_deliveries')->whereIn('inbox_id', $inboxIds)->delete();
                DB::table('notification_inbox')->whereIn('user_id', $this->userIds)->delete();
                DB::table('notification_events')->whereIn('id', $this->eventIds)->delete();
                foreach (['notification_preferences', 'notification_cursors', 'push_installations', 'auth_devices'] as $table) {
                    DB::table($table)->whereIn('user_id', $this->userIds)->delete();
                }
                DB::table('personal_access_tokens')->whereIn('tokenable_id', $this->userIds)->delete();
                DB::table('role_user')->whereIn('user_id', $this->userIds)->delete();
                DB::table('user_sites')->whereIn('user_id', $this->userIds)->delete();
                DB::table('users')->whereIn('id', $this->userIds)->delete();
            }
            if (isset($this->role)) {
                $this->role->permissions()->detach();
                $this->role->delete();
            }
            if (isset($this->site)) {
                Site::query()->whereIn('id', $this->additionalSites)->delete();
                $this->site->delete();
            }
        } finally {
            Carbon::setTestNow();
            parent::tearDown();
        }
    }

    protected function newUser(bool $withSite = true): User
    {
        $user = User::factory()->create();
        $this->userIds[] = $user->id;
        $user->roles()->attach($this->role);
        if ($withSite) {
            $user->sites()->attach($this->site);
        }

        return $user;
    }

    protected function otherSite(): Site
    {
        $site = Site::query()->create(['code' => 'NTO-'.Str::random(16), 'name' => 'Điểm khác']);
        $this->additionalSites[] = $site->id;

        return $site;
    }

    protected function record(string $suffix = 'one', ?DateTimeImmutable $expires = null): NotificationEvent
    {
        $event = DB::transaction(fn () => app(RecordNotificationEvent::class)->record(hash('sha256', $this->runId.$suffix), 'fixture.notification', 'purchase', ['id' => $this->runId.$suffix, 'version' => 1], [$this->site->id], expiresAt: $expires));
        $this->eventIds[] = $event->id;

        return $event;
    }

    protected function dispatch(string $suffix = 'one'): NotificationEvent
    {
        $event = $this->record($suffix);
        app(DispatchNotificationEvent::class)->dispatch($event->id);

        return $event;
    }

    protected function install(?User $user = null, ?AuthDevice $device = null): array
    {
        return app(RegisterPushInstallation::class)->register($user ?? $this->actor, $device ?? $this->device, (string) Str::uuid(),
            ['fid' => 'fixture-fid-'.Str::random(24), 'platform' => 'android', 'permission_status' => 'authorized']);
    }
}

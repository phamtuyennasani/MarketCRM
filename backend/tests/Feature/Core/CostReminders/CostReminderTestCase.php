<?php

namespace Tests\Feature\Core\CostReminders;

use App\Models\Lot;
use App\Models\NotificationEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\Notifications\FrozenClock;
use Tests\Support\UsesCommittedTransferDatabase;

abstract class CostReminderTestCase extends SalesTestCase
{
    use AuthenticatesApiDevice, UsesCommittedTransferDatabase;

    protected FrozenClock $clock;

    protected FakePushGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-05T16:59:59.999999Z'));
        app()->instance(Clock::class, $this->clock);
        $this->gateway = new FakePushGateway;
        app()->instance(PushGateway::class, $this->gateway);
        Queue::fake();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            Carbon::setTestNow();
        }
    }

    /** @param list<array{qty?:string,due?:string|null,cost?:string|null}> $specifications */
    protected function openingLots(array $specifications = [['qty' => '2', 'due' => '2026-12-05']]): void
    {
        $this->lots = $this->openLotsAt($this->site, $specifications, 'primary');
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'cost-reminder-period', [
            'start_date' => '2026-12-02', 'end_date' => '2026-12-03',
        ]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'cost-reminder-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'cost-reminder-shift', [
            'site_id' => $this->site->id, 'business_period_id' => $period['document_id'],
        ])['document_id'];
    }

    /**
     * @param  list<array{qty?:string,due?:string|null,cost?:string|null}>  $specifications
     * @return list<Lot>
     */
    protected function openLotsAt(Site $site, array $specifications, string $key): array
    {
        $total = Quantity::of('0');
        $lines = [];
        foreach ($specifications as $index => $specification) {
            $qty = $specification['qty'] ?? '2';
            $total = $total->plus(Quantity::of($qty));
            $lines[] = ['lot_code' => 'REMINDER-'.$key.'-'.$index, 'product_id' => $this->product->id,
                'condition' => 'SELLABLE', 'qty' => $qty, 'origin_received_at' => '2026-12-02T18:00:00Z',
                'unit_cost' => $specification['cost'] ?? null, 'cost_due_date' => $specification['due'] ?? null];
        }
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'reminder-opening-'.$key, [
            'site_id' => $site->id, 'code' => 'REMINDER-OPENING-'.$key, 'opening_at' => '2026-12-03T00:00:00Z',
            'count_confirmed' => true, 'counted_total_qty' => $total->toString(), 'lines' => $lines,
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'reminder-post-opening-'.$key, ['opening_balance_id' => $opening['document_id'], 'version' => 1]);

        return Lot::query()->where('opening_balance_id', $opening['document_id'])->orderBy('lot_code')->get()->all();
    }

    protected function afterDue(): void
    {
        $this->clock->advance('+1 microsecond');
    }

    /** @return array<string, mixed> */
    protected function price(Lot $lot, string $cost = '10000', string $key = 'reminder-price'): array
    {
        return app(PostLotCostVersion::class)->handle($this->actor, $lot->id, $key, ['site_id' => $this->site->id,
            'version' => $lot->fresh()->version, 'unit_cost' => $cost, 'reason' => 'Đã nhận giá nhà cung cấp và xác minh theo lô.']);
    }

    /** @param list<string> $permissions */
    protected function recipient(array $permissions = ['costs.view', 'notifications.view'], ?Site $site = null, bool $active = true): User
    {
        $user = User::factory()->create(['is_active' => $active]);
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach($site ?? $this->site);

        return $user;
    }

    protected function reminderFor(?User $user = null): NotificationEvent
    {
        $date = $this->clock->now()->setTimezone(new DateTimeZone(CostReminderSourceResolver::TIMEZONE))->format('Y-m-d');

        return NotificationEvent::query()->where('event_key', CostReminderSourceResolver::eventKey(($user ?? $this->actor)->id, $date))->sole();
    }

    protected function install(?User $user = null): void
    {
        $user ??= $this->actor;
        $device = $this->authenticateApiDevice($user);
        app(RegisterPushInstallation::class)->register($user, $device, (string) Str::uuid(), [
            'fid' => 'cost-reminder-test-'.Str::random(32), 'platform' => 'android', 'permission_status' => 'authorized',
        ]);
    }
}

<?php

namespace Tests\Feature\Core\Notifications;

use App\Models\AuthDevice;
use App\Models\Lot;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\PushInstallation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Notifications\Actions\DispatchNotificationEvent;
use App\Modules\Notifications\Actions\RecoverNotificationOutbox;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Gateways\FakePushGateway;
use App\Modules\Notifications\Gateways\PushFailure;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\NotificationInboxService;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Modules\Purchasing\Notifications\PurchasingSourceResolver;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Database\TestDatabaseGuard;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Feature\Core\Sales\SalesTestCase;
use Tests\Support\Notifications\FrozenClock;

class RealStockSourceLifecycleTest extends SalesTestCase
{
    private FrozenClock $clock;

    private FakePushGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z'));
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

    public function test_nt02_real_purchasing_outbox_survives_process_death_after_commit_then_retry_and_lost_provider_response_without_reposting_stock(): void
    {
        $this->stock(['40']);
        $receiver = $this->recipient();
        $session = $this->device($receiver);
        $this->installation($receiver, $session);
        $event = $this->dispatchedEvent('20', 'recovery');
        $this->assertInstanceOf(PurchasingSourceResolver::class, app(SourceRegistry::class)->require($event->type));
        $this->assertEqualsCanonicalizing([$this->actor->id, $receiver->id], $event->recipient_ids);
        $before = $this->businessState();
        $this->assertSame('PENDING', $event->status);
        $this->assertDatabaseCount('notification_inbox', 0);

        $worker = $this->crashAfterCommittedLease($event);
        $this->assertSame('PROCESSING', $worker['status']);
        $this->assertSame(0, $worker['transaction_level']);
        $this->assertNotSame((int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id, $worker['connection_id']);
        $this->assertSame('PROCESSING', $event->fresh()->status);
        $this->assertNotNull($event->fresh()->lease_token);
        $this->assertGreaterThan($this->clock->now(), $event->fresh()->lease_until);
        $this->assertDatabaseCount('notification_inbox', 0);
        $recovery = app(RecoverNotificationOutbox::class);
        $this->assertSame(['events' => 0, 'deliveries' => 0, 'errors' => 0], $recovery->run());
        $this->assertSame($before, $this->businessState());

        $this->clock->advance('+3 minutes');
        $this->gateway->outcomes = [new PushFailure('TIMEOUT'), new RuntimeException('Provider accepted but its response was lost.')];
        $this->assertSame(0, $recovery->run()['errors']);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $receiver->id)->sole();
        $delivery = NotificationDelivery::query()->where('inbox_id', $inbox->id)->sole();
        $this->assertSame('DISPATCHED', $event->fresh()->status);
        $this->assertSame('RETRY', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertDatabaseCount('notification_inbox', 2);
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertSame($before, $this->businessState());

        $this->clock->advance('+1 minute');
        $this->assertSame(1, $recovery->run()['errors']);
        $this->assertSame('SENDING', $delivery->fresh()->status);
        $this->assertSame(2, $delivery->fresh()->attempts);
        $this->assertCount(2, $this->gateway->sent);
        $this->assertSame(['events' => 0, 'deliveries' => 0, 'errors' => 0], $recovery->run());
        $this->assertSame($before, $this->businessState());

        $this->clock->advance('+3 minutes');
        $this->assertSame(0, $recovery->run()['errors']);
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertSame(3, $delivery->fresh()->attempts);
        $this->assertCount(3, $this->gateway->sent);
        foreach ($this->gateway->sent as $sent) {
            $this->assertSame(['title' => 'MarketCRM', 'body' => 'Bạn có thông báo mới'], $sent['payload']['notification']);
            $this->assertSame(['notification_id', 'link_token'], array_keys($sent['payload']['data']));
            $this->assertSame($inbox->id, $sent['payload']['data']['notification_id']);
        }
        $this->assertNull($inbox->fresh()->read_at);
        $this->assertSame(1, app(NotificationInboxService::class)->unreadCount($receiver));
        $this->assertSame(1, (int) DB::table('notification_cursors')->where('user_id', $receiver->id)->value('last_sequence'));
        $this->assertSame(['events' => 0, 'deliveries' => 0, 'errors' => 0], $recovery->run());
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
        $this->assertDatabaseCount('notification_inbox', 2);
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertSame($before, $this->businessState());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }

    /** @return array<string, array{string}> */
    public static function revocationMethods(): array
    {
        return ['logout' => ['logout'], 'device revoke' => ['device']];
    }

    #[DataProvider('revocationMethods')]
    public function test_nt06_pending_real_purchasing_delivery_cannot_cross_accounts_after_device_revocation_and_rebind(string $method): void
    {
        $this->stock(['40']);
        $first = $this->recipient();
        $sessionA = $this->device($first);
        $installation = $this->installation($first, $sessionA);
        $event = $this->dispatchedEvent('20', 'old-account');
        app(DispatchNotificationEvent::class)->dispatch($event->id);
        $inboxA = NotificationInbox::query()->where('event_id', $event->id)->where('user_id', $first->id)->sole();
        $oldDelivery = NotificationDelivery::query()->where('inbox_id', $inboxA->id)->sole();
        $this->assertSame('PENDING', $oldDelivery->status);
        $second = $this->recipient();
        $sessionB = $this->device($second);
        $before = $this->businessState();
        $this->useDevice($sessionB);
        $replacement = ['platform' => 'android', 'permission_status' => 'authorized', 'fid' => 'real-source-rebound-'.Str::random(24),
            'binding_secret' => $installation['binding_secret']];
        $this->putJson('/api/v1/me/push-installations/'.$installation['installation_id'], $replacement)->assertForbidden();

        $this->useDevice($sessionA);
        if ($method === 'logout') {
            $this->postJson('/api/v1/auth/logout')->assertOk();
        } else {
            $this->deleteJson('/api/v1/auth/devices/'.$sessionA['device']->id)->assertOk();
        }
        $this->assertNotNull($sessionA['device']->fresh()->revoked_at);
        $this->assertNull($sessionA['device']->fresh()->token_id);
        $this->assertNotNull(PushInstallation::query()->findOrFail($installation['installation_id'])->revoked_at);
        $this->assertSame('CANCELLED', $oldDelivery->fresh()->status);
        $this->useDevice($sessionA);
        $this->getJson('/api/v1/notifications')->assertUnauthorized();

        $this->useDevice($sessionB);
        $rebound = $this->putJson('/api/v1/me/push-installations/'.$installation['installation_id'], $replacement)
            ->assertOk()->assertJsonPath('binding_version', 3)->json();
        $current = PushInstallation::query()->findOrFail($installation['installation_id']);
        $this->assertSame($second->id, $current->user_id);
        $this->assertSame($sessionB['device']->id, $current->auth_device_id);
        $this->assertNotSame($installation['binding_secret'], $rebound['binding_secret']);
        $this->assertSame(1, $oldDelivery->fresh()->binding_version);
        $this->assertFalse(app(SendPushDelivery::class)->send($oldDelivery->id));
        $this->assertSame(0, app(RecoverNotificationOutbox::class)->run()['errors']);
        $this->assertSame([], $this->gateway->sent);
        $this->getJson('/api/v1/notifications/'.$inboxA->id)->assertNotFound();
        $this->putJson('/api/v1/notifications/'.$inboxA->id.'/read')->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->assertNull($inboxA->fresh()->read_at);
        $this->assertSame($before, $this->businessState());

        $later = $this->dispatchedEvent('20', 'new-account');
        app(DispatchNotificationEvent::class)->dispatch($later->id);
        $inboxB = NotificationInbox::query()->where('event_id', $later->id)->where('user_id', $second->id)->sole();
        $newDelivery = NotificationDelivery::query()->where('inbox_id', $inboxB->id)->sole();
        $afterNewStock = $this->businessState();
        $this->assertSame(3, $newDelivery->binding_version);
        $this->assertTrue(app(SendPushDelivery::class)->send($newDelivery->id));
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame($inboxB->id, $this->gateway->sent[0]['payload']['data']['notification_id']);
        $this->assertSame(['title' => 'MarketCRM', 'body' => 'Bạn có thông báo mới'], $this->gateway->sent[0]['payload']['notification']);
        $this->getJson('/api/v1/notifications/'.$inboxB->id)->assertOk()->assertJsonPath('id', $inboxB->id);
        $this->assertNull($inboxB->fresh()->read_at);
        $this->assertSame($afterNewStock, $this->businessState());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }

    public function test_nt07_two_api_devices_share_read_state_but_an_older_watermark_does_not_read_a_new_real_purchasing_event(): void
    {
        $this->stock(['40']);
        $receiver = $this->recipient();
        $sessionA = $this->device($receiver);
        $sessionB = $this->device($receiver, 'ipados');
        $this->assertNotSame($sessionA['device']->id, $sessionB['device']->id);
        $firstEvent = $this->dispatchedEvent('10', 'watermark-first');
        app(DispatchNotificationEvent::class)->dispatch($firstEvent->id);
        $secondEvent = $this->dispatchedEvent('10', 'watermark-second');
        app(DispatchNotificationEvent::class)->dispatch($secondEvent->id);
        $first = NotificationInbox::query()->where('event_id', $firstEvent->id)->where('user_id', $receiver->id)->sole();
        $second = NotificationInbox::query()->where('event_id', $secondEvent->id)->where('user_id', $receiver->id)->sole();
        $this->useDevice($sessionA);
        $page = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread_count', 2)->assertJsonPath('through_sequence', 2)->json();
        $this->assertNull($first->read_at);
        $this->clock->advance('+1 minute');
        $laterEvent = $this->dispatchedEvent('20', 'watermark-later');
        app(DispatchNotificationEvent::class)->dispatch($laterEvent->id);
        $later = NotificationInbox::query()->where('event_id', $laterEvent->id)->where('user_id', $receiver->id)->sole();
        $beforeRead = $this->businessState();

        $this->useDevice($sessionB);
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 3);
        $this->putJson('/api/v1/notifications/'.$first->id.'/read')->assertOk();
        $firstReadAt = $first->fresh()->read_at->format('U.u');
        $this->useDevice($sessionA);
        $this->getJson('/api/v1/notifications/'.$first->id)->assertOk()->assertJsonPath('read_at', $first->fresh()->read_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 2);
        $this->useDevice($sessionB);
        $this->putJson('/api/v1/notifications/read-all', ['through_sequence' => $page['through_sequence'], 'watermark' => $page['watermark']])
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('unread_count', 1);
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertNull($later->fresh()->read_at);
        $this->assertSame($firstReadAt, $first->fresh()->read_at->format('U.u'));
        $this->clock->advance('+1 minute');
        $this->useDevice($sessionA);
        $this->putJson('/api/v1/notifications/'.$first->id.'/read')->assertOk();
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 1);
        $this->assertSame($firstReadAt, $first->fresh()->read_at->format('U.u'));
        $this->getJson('/api/v1/notifications?read=unread')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $later->id);
        $this->assertSame(3, (int) DB::table('notification_cursors')->where('user_id', $receiver->id)->value('last_sequence'));
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->assertSame($beforeRead, $this->businessState());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }

    public function test_real_cost_reminder_retry_stops_after_a_zero_price_is_posted_without_altering_stock_or_automatically_reading_the_inbox(): void
    {
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'lifecycle-cost-opening', ['site_id' => $this->site->id,
            'code' => 'LIFECYCLE-COST', 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '2',
            'lines' => [['lot_code' => 'LIFECYCLE-COST-LOT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '2',
                'origin_received_at' => '2026-11-30T18:00:00Z', 'cost_due_date' => '2026-12-01']]]);
        app(PostOpeningBalance::class)->handle($this->actor, 'lifecycle-cost-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $session = $this->device($this->actor);
        $this->installation($this->actor, $session);
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
        $event = NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->sole();
        $before = $this->businessState();
        $this->gateway->outcomes = [new PushFailure('TIMEOUT')];
        $recovery = app(RecoverNotificationOutbox::class);
        $this->assertSame(0, $recovery->run()['errors']);
        $inbox = NotificationInbox::query()->where('event_id', $event->id)->sole();
        $delivery = NotificationDelivery::query()->where('inbox_id', $inbox->id)->sole();
        $this->assertSame('RETRY', $delivery->status);
        $this->assertSame($before, $this->businessState());
        $lot = Lot::query()->where('opening_balance_id', $opening['document_id'])->sole();
        app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'lifecycle-cost-zero', ['site_id' => $this->site->id,
            'version' => $lot->version, 'unit_cost' => '0', 'reason' => 'Đã xác nhận lô được tặng']);
        $afterPrice = $this->businessState();
        $this->assertSame($before['stock_events'], $afterPrice['stock_events']);
        $this->assertSame($before['stock_movements'], $afterPrice['stock_movements']);
        $this->assertSame($before['stock_balances'], $afterPrice['stock_balances']);
        $this->clock->advance('+1 minute');
        $this->assertSame(0, $recovery->run()['errors']);
        $this->assertSame('CANCELLED', $delivery->fresh()->status);
        $this->assertSame('SOURCE_RESOLVED', $delivery->fresh()->error_code);
        $this->assertCount(1, $this->gateway->sent);
        $this->assertNotNull(app(NotificationInboxService::class)->detail($this->actor, $inbox->id)['resolved_at']);
        $this->assertNull($inbox->fresh()->read_at);
        $this->assertSame(1, NotificationInbox::query()->where('event_id', $event->id)->count());
        $this->assertSame(0, $recovery->run()['errors']);
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame($afterPrice, $this->businessState());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }

    private function recipient(): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', ['notifications.view', 'purchase-plans.view', 'goods-receipts.create'])->pluck('id'));
        $user->roles()->attach($role);
        $user->sites()->attach($this->site);

        return $user;
    }

    /** @return array{device:AuthDevice,token:string} */
    private function device(User $user, string $platform = 'android'): array
    {
        $expires = $this->clock->now()->modify('+30 days');
        $token = $user->createToken('Real source lifecycle', ['*'], $expires);
        $device = $user->authDevices()->create(['token_id' => $token->accessToken->id, 'name' => 'Real source lifecycle',
            'platform' => $platform, 'expires_at' => $expires]);

        return ['device' => $device, 'token' => $token->plainTextToken];
    }

    /** @param array{device:AuthDevice,token:string} $session */
    private function useDevice(array $session): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($session['token']);
    }

    /** @param array{device:AuthDevice,token:string} $session
     * @return array{installation_id:string,binding_version:int,binding_secret:string}
     */
    private function installation(User $user, array $session): array
    {
        return app(RegisterPushInstallation::class)->register($user, $session['device'], (string) Str::uuid(),
            ['fid' => 'real-stock-source-'.Str::random(32), 'platform' => $session['device']->platform, 'permission_status' => 'authorized']);
    }

    private function dispatchedEvent(string $quantity, string $suffix): NotificationEvent
    {
        $supplier = Supplier::factory()->create();
        $commands = app(PurchasePlanCommands::class);
        $saved = $commands->save($this->actor, 'lifecycle-plan-create-'.$suffix, [
            'code' => 'PN-'.strtoupper(substr(md5($suffix), 0, 8)),
            'supplier_id' => $supplier->id, 'site_id' => $this->site->id, 'expected_date' => '2026-12-03',
            'lines' => [['product_id' => $this->product->id, 'planned_qty' => $quantity, 'expected_date' => '2026-12-03']],
        ]);
        $commands->send($this->actor, $saved['document_id'], 'lifecycle-plan-send-'.$suffix, ['site_id' => $this->site->id, 'version' => $saved['version']]);

        return NotificationEvent::query()->where('type', PurchasingNotifications::SENT)->where('source_ref->id', $saved['document_id'])->sole();
    }

    /** @return array<string,array{count:int,sha256:string}> */
    private function businessState(): array
    {
        $result = [];
        foreach (['stock_events', 'stock_movements', 'stock_balances', 'lots', 'lot_cost_versions', 'opening_balances',
            'goods_receipts', 'transfers', 'transfer_lines', 'transfer_receipts', 'transfer_receipt_lines', 'sales', 'sale_items'] as $table) {
            $hashes = DB::table($table)->get()->map(fn ($row): string => app(CanonicalPayload::class)->hash((array) $row))->all();
            sort($hashes, SORT_STRING);
            $result[$table] = ['count' => count($hashes), 'sha256' => hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR))];
        }

        return $result;
    }

    /** @return array{status:string,transaction_level:int,connection_id:int} */
    private function crashAfterCommittedLease(NotificationEvent $event): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        $this->assertSame(0, DB::transactionLevel());
        $input = ['event_id' => $event->id, 'now' => $this->clock->now()->format('Y-m-d\TH:i:s.u\Z'), 'connection' => DB::connection()->getConfig(),
            'report_connection' => DB::connection('mysql_report')->getConfig(),
            'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts')];
        $process = new Process([PHP_BINARY, __DIR__.'/Support/real-stock-lifecycle-worker.php'], base_path(),
            ['APP_ENV' => 'testing'], timeout: 120);
        $process->setInput(json_encode($input, JSON_THROW_ON_ERROR));
        try {
            $process->run();
            $this->assertSame(75, $process->getExitCode(), 'Worker must terminate after a real committed notification lease.');

            return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            if ($process->isRunning()) {
                $process->stop(0.5);
            }
        }
    }
}

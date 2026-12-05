<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Notifications;

use App\Models\AuthDevice;
use App\Models\BusinessPeriod;
use App\Models\Customer;
use App\Models\NotificationDelivery;
use App\Models\NotificationEvent;
use App\Models\NotificationInbox;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PushInstallation;
use App\Models\Reason;
use App\Models\ReceivableCutoverBatch;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\StockCount;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Notifications\Actions\RecoverNotificationOutbox;
use App\Modules\Notifications\Actions\RegisterPushInstallation;
use App\Modules\Notifications\Actions\SendPushDelivery;
use App\Modules\Notifications\Events\OfficeNotificationReceived;
use App\Modules\Notifications\Gateways\FcmHttpV1PushGateway;
use App\Modules\Notifications\Gateways\PushAddress;
use App\Modules\Notifications\Gateways\PushFailure;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Payments\Notifications\PaymentReceiptNotifications;
use App\Modules\Purchasing\Actions\PostAdminDirectReceipt;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Sales\Notifications\SaleNotifications;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\Notifications\FrozenClock;
use Tests\Support\UsesCommittedTransferDatabase;

final class FirebasePushAndBroadcastTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private FrozenClock $clock;

    private User $admin;

    private Site $siteA;

    private Site $siteB;

    private string $serviceAccountJson;

    private string $publicKeyPem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-04T09:00:00.000000Z'));
        $this->app->instance(Clock::class, $this->clock);

        [$privatePem, $publicPem] = $this->generateEphemeralRsaKeypair();
        $this->publicKeyPem = $publicPem;
        $this->serviceAccountJson = json_encode([
            'type' => 'service_account',
            'project_id' => 'marketcrm-firebase-test',
            'client_email' => 'firebase-adminsdk@marketcrm-firebase-test.iam.gserviceaccount.com',
            'private_key' => $privatePem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR);

        config([
            'payments.enabled' => true,
            'notifications.push_enabled' => true,
            'notifications.push_driver' => 'fcm',
            'notifications.dispatch_after_commit' => false,
            'notifications.project' => 'marketcrm-firebase-test',
            'notifications.environment' => 'staging',
            'notifications.fcm.project_id' => 'marketcrm-firebase-test',
            'notifications.fcm.credentials_json' => $this->serviceAccountJson,
            'notifications.fcm.credentials_path' => '',
            'notifications.fcm.android_channel_id' => 'marketcrm_alerts',
        ]);
        Cache::flush();

        $this->siteA = Site::factory()->create(['code' => 'SAP-A', 'name' => 'Sạp A']);
        $this->siteB = Site::factory()->create(['code' => 'SAP-B', 'name' => 'Sạp B']);
        $this->admin = User::factory()->create(['username' => 'admin.fcm', 'password' => 'StrongPass123!']);
        $managerRole = Role::query()->where('code', 'manager')->firstOrFail();
        $this->admin->roles()->attach($managerRole->id);
        $this->admin->sites()->attach([$this->siteA->id, $this->siteB->id]);
    }

    public function test_fcm_http_v1_gateway_signs_rs256_jwt_caches_oauth_token_and_maps_error_codes(): void
    {
        $gateway = app(PushGateway::class);
        $this->assertInstanceOf(FcmHttpV1PushGateway::class, $gateway);

        $oauthCalls = 0;
        $fcmCalls = 0;
        $capturedJwt = null;
        $capturedBody = null;

        Http::fake([
            'https://oauth2.googleapis.com/token' => function (HttpRequest $request) use (&$oauthCalls, &$capturedJwt) {
                $oauthCalls++;
                $capturedJwt = (string) ($request->data()['assertion'] ?? '');

                return Http::response([
                    'access_token' => 'ya29.test-fcm-access-token',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ], 200);
            },
            'https://fcm.googleapis.com/v1/projects/marketcrm-firebase-test/messages:send' => function (HttpRequest $request) use (&$fcmCalls, &$capturedBody) {
                $fcmCalls++;
                $capturedBody = $request->data();

                return Http::response([
                    'name' => 'projects/marketcrm-firebase-test/messages/msg-'.$fcmCalls,
                ], 200);
            },
        ]);

        $address = new PushAddress('fcm-device-token-001', 'marketcrm-firebase-test', 'staging');
        $payload = [
            'notification' => ['title' => 'MarketCRM', 'body' => 'Bạn có thông báo mới'],
            'data' => ['notification_id' => (string) Str::uuid(), 'link_token' => str_repeat('a', 64)],
        ];

        // First call exchanges signed RS256 JWT for OAuth token and sends FCM v1 message.
        $msg1 = $gateway->send($address, $payload, 3600);
        $this->assertSame('projects/marketcrm-firebase-test/messages/msg-1', $msg1);
        $this->assertSame(1, $oauthCalls);
        $this->assertSame(1, $fcmCalls);
        $this->assertIsString($capturedJwt);

        // Verify the RS256 signature using the matching public key!
        $parts = explode('.', $capturedJwt);
        $this->assertCount(3, $parts);
        $sig = base64_decode(strtr($parts[2], '-_', '+/'), true);
        $this->assertIsString($sig);
        $this->assertSame(1, openssl_verify($parts[0].'.'.$parts[1], $sig, $this->publicKeyPem, OPENSSL_ALGO_SHA256));

        // Verify FCM v1 payload structure.
        $this->assertSame('fcm-device-token-001', $capturedBody['message']['token']);
        $this->assertSame('HIGH', $capturedBody['message']['android']['priority']);
        $this->assertSame('3600s', $capturedBody['message']['android']['ttl']);
        $this->assertSame('marketcrm_alerts', $capturedBody['message']['android']['notification']['channel_id']);
        $this->assertSame('10', $capturedBody['message']['apns']['headers']['apns-priority']);

        // Second call reuses cached OAuth token!
        $msg2 = $gateway->send($address, $payload, 1800);
        $this->assertSame('projects/marketcrm-firebase-test/messages/msg-2', $msg2);
        $this->assertSame(1, $oauthCalls);
        $this->assertSame(2, $fcmCalls);

        // Project mismatch is rejected as CONFIGURATION_ERROR before network call.
        try {
            $gateway->send(new PushAddress('tok', 'wrong-project', 'staging'), $payload, 600);
            $this->fail('Expected CONFIGURATION_ERROR on project mismatch.');
        } catch (PushFailure $e) {
            $this->assertSame('CONFIGURATION_ERROR', $e->errorCode);
        }

        // Error mapping: 404 UNREGISTERED -> invalidAddress = true; 429 -> retryAfter parsed.
        Http::swap(new HttpFactory);
        Http::fake([
            'https://fcm.googleapis.com/v1/projects/marketcrm-firebase-test/messages:send' => Http::sequence()
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                ->push(['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'details' => [['errorCode' => 'QUOTA_EXCEEDED']]]], 429, ['Retry-After' => '45'])
                ->push(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'The registration token is not a valid FCM registration token']], 400),
        ]);

        try {
            $gateway->send($address, $payload, 600);
            $this->fail('Expected UNREGISTERED failure.');
        } catch (PushFailure $e) {
            $this->assertSame('UNREGISTERED', $e->errorCode);
            $this->assertTrue($e->invalidAddress);
        }

        try {
            $gateway->send($address, $payload, 600);
            $this->fail('Expected QUOTA_EXCEEDED failure.');
        } catch (PushFailure $e) {
            $this->assertSame('QUOTA_EXCEEDED', $e->errorCode);
            $this->assertSame(429, $e->httpStatus);
            $this->assertSame(45, $e->retryAfter);
        }

        try {
            $gateway->send($address, $payload, 600);
            $this->fail('Expected INVALID_ARGUMENT invalidAddress failure.');
        } catch (PushFailure $e) {
            $this->assertSame('INVALID_ARGUMENT', $e->errorCode);
            $this->assertTrue($e->invalidAddress);
        }
    }

    public function test_admin_broadcast_announcement_delivers_inbox_and_fcm_push_and_blocks_staff(): void
    {
        $staffA = User::factory()->create(['username' => 'staff.bcast.a', 'password' => 'StrongPass123!']);
        $leaderB = User::factory()->create(['username' => 'leader.bcast.b', 'password' => 'StrongPass123!']);
        $staffRole = Role::query()->where('code', 'staff')->firstOrFail();
        $leaderRole = Role::query()->where('code', 'leader')->firstOrFail();
        $staffA->roles()->attach($staffRole->id);
        $staffA->sites()->attach($this->siteA->id);
        $leaderB->roles()->attach($leaderRole->id);
        $leaderB->sites()->attach($this->siteB->id);

        $staffToken = $this->loginMobileAndRegisterPush($staffA, 'fcm-token-staff-a', 'android');
        $leaderToken = $this->loginMobileAndRegisterPush($leaderB, 'fcm-token-leader-b', 'ios');

        $sentTokens = [];
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.bcast-token', 'expires_in' => 3600], 200),
            'https://fcm.googleapis.com/v1/projects/marketcrm-firebase-test/messages:send' => function (HttpRequest $request) use (&$sentTokens) {
                $token = (string) ($request->data()['message']['token'] ?? '');
                $sentTokens[] = $token;

                return Http::response(['name' => 'projects/marketcrm-firebase-test/messages/bcast-'.count($sentTokens)], 200);
            },
        ]);

        // 1. Staff cannot send Admin broadcast announcement on Office API!
        $this->actingAs($staffA, 'web');
        $this->postJson('/api/office/v1/notifications/announcements', [
            'scope_type' => 'ALL_SITES',
            'title' => 'Thông báo trái phép',
            'body' => 'Nhân viên không được gửi thông báo tổng',
        ], ['Idempotency-Key' => 'staff-bcast-denied'])->assertForbidden();

        // 2. Admin checks push status (no secrets leaked) and sends ALL_SITES broadcast announcement!
        $this->actingAs($this->admin, 'web');
        $statusRes = $this->getJson('/api/office/v1/notifications/push/status')
            ->assertOk()
            ->assertJsonPath('data.push_enabled', true)
            ->assertJsonPath('data.push_driver', 'fcm')
            ->assertJsonPath('data.credentials_configured', true);
        $this->assertStringNotContainsString('PRIVATE KEY', $statusRes->getContent() ?: '');

        $res = $this->postJson('/api/office/v1/notifications/announcements', [
            'scope_type' => 'ALL_SITES',
            'title' => 'Thông báo lịch họp chợ đầu tuần',
            'body' => 'Toàn bộ các sạp chốt sổ trước 18h hôm nay để kiểm kê tổng.',
            'expires_in_hours' => 48,
        ], ['Idempotency-Key' => 'admin-bcast-all-1'])->assertOk();
        $announcementId = $res->json('document_id');
        $this->assertGreaterThanOrEqual(3, $res->json('recipient_count'));

        // Idempotent replay returns exact same announcement without duplicating events!
        $this->postJson('/api/office/v1/notifications/announcements', [
            'scope_type' => 'ALL_SITES',
            'title' => 'Thông báo lịch họp chợ đầu tuần',
            'body' => 'Toàn bộ các sạp chốt sổ trước 18h hôm nay để kiểm kê tổng.',
            'expires_in_hours' => 48,
        ], ['Idempotency-Key' => 'admin-bcast-all-1'])
            ->assertOk()
            ->assertJsonPath('document_id', $announcementId);

        // Recover outbox -> dispatches inbox + sends real FCM HTTP v1 calls!
        $outboxCounts = app(RecoverNotificationOutbox::class)->run();
        $this->assertSame(1, $outboxCounts['events']);
        $this->assertSame(2, $outboxCounts['deliveries']);
        $this->assertEqualsCanonicalizing(['fcm-token-staff-a', 'fcm-token-leader-b'], $sentTokens);

        // Both mobile users see the announcement in their inbox with full title/body!
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications?category=announcement', ['Authorization' => 'Bearer '.$staffToken])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source.title', 'Thông báo lịch họp chợ đầu tuần')
            ->assertJsonPath('data.0.source.route', '/crm/notifications/announcements/'.$announcementId);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications?category=announcement', ['Authorization' => 'Bearer '.$leaderToken])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source.title', 'Thông báo lịch họp chợ đầu tuần');

        // 3. SELECTED_SITES (Site A only) reaches staffA, NOT leaderB!
        $sentTokens = [];
        $this->app['auth']->forgetGuards();
        $siteARes = $this->actingAs($this->admin, 'web')->postJson('/api/office/v1/notifications/announcements', [
            'scope_type' => 'SELECTED_SITES',
            'site_ids' => [$this->siteA->id],
            'title' => 'Thông báo riêng Sạp A',
            'body' => 'Sạp A kiểm tra xe hàng nhà cung cấp vào 5h sáng mai.',
        ], ['Idempotency-Key' => 'admin-bcast-site-a'])->assertOk();
        app(RecoverNotificationOutbox::class)->run();
        $this->assertSame(['fcm-token-staff-a'], $sentTokens);

        // Admin views announcement list & detail with live delivery summary!
        $this->actingAs($this->admin, 'web');
        $this->getJson('/api/office/v1/notifications/announcements')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2);
        $this->getJson('/api/office/v1/notifications/announcements/'.$siteARes->json('document_id'))
            ->assertOk()
            ->assertJsonPath('data.delivery_summary.push_accepted', 1);

        // Retry config errors endpoint works for Admin.
        $this->postJson('/api/office/v1/notifications/push/retry-config-errors')
            ->assertOk()
            ->assertJsonPath('requeued', 0);
    }

    public function test_posting_payment_receipt_notifies_site_managers_via_fcm_without_leaking_amounts_or_notifying_other_sites(): void
    {
        // Setup Site A ready + CASH shift open, with:
        // - staffA (cashier with payments.receive + sales.create, NOT a site manager)
        // - leaderA (manages Site A: leader + payments.view, has FCM installation)
        // - admin (manages Site A & B, has FCM installation)
        // - leaderB (manages Site B ONLY, has FCM installation -> MUST NOT receive Site A receipts!)
        $leaderRole = Role::query()->where('code', 'leader')->firstOrFail();
        $paymentsView = Permission::query()->where('code', 'payments.view')->firstOrFail();
        $leaderRole->permissions()->syncWithoutDetaching([$paymentsView->id]);

        $staffCashierRole = Role::factory()->create(['code' => 'stall_cashier_test', 'name' => 'Nhân viên thu ngân sạp']);
        $staffCashierRole->permissions()->sync(
            Permission::query()->whereIn('code', [
                'catalog.view', 'customers.view', 'notifications.view', 'stock.view',
                'sales.view', 'sales.create', 'payments.view', 'payments.receive', 'shifts.view',
            ])->pluck('id')
        );

        $staffA = User::factory()->create(['username' => 'staff.rcpt.a', 'password' => 'StrongPass123!']);
        $staffA->roles()->attach($staffCashierRole->id);
        $staffA->sites()->attach($this->siteA->id);

        $leaderA = User::factory()->create(['username' => 'leader.rcpt.a', 'password' => 'StrongPass123!']);
        $leaderA->roles()->attach($leaderRole->id);
        $leaderA->sites()->attach($this->siteA->id);

        $leaderB = User::factory()->create(['username' => 'leader.rcpt.b', 'password' => 'StrongPass123!']);
        $leaderB->roles()->attach($leaderRole->id);
        $leaderB->sites()->attach($this->siteB->id);

        [$shiftId, $customer, $product] = $this->prepareCashShiftOnSiteA();
        // Drain pre-test stock-count/shift fixture events before registering mobile push tokens.
        app(RecoverNotificationOutbox::class)->run();

        $this->loginMobileAndRegisterPush($staffA, 'fcm-token-staff-a', 'android');
        $leaderAToken = $this->loginMobileAndRegisterPush($leaderA, 'fcm-token-leader-a', 'android');
        $adminToken = $this->loginMobileAndRegisterPush($this->admin, 'fcm-token-admin', 'ios');
        $leaderBToken = $this->loginMobileAndRegisterPush($leaderB, 'fcm-token-leader-b', 'android');

        // 1. staffA posts a checkout sale receipt (5kg x 40,000 = 200,000; pays 100,000 cash, 100,000 debt)
        $saleInput = [
            'site_id' => $this->siteA->id,
            'expected_shift_id' => $shiftId,
            'sale_kind' => 'WHOLESALE',
            'customer_id' => $customer->id,
            'groups' => [[
                'product_id' => $product->id,
                'total_qty' => '5',
                'unit_price' => '40000',
            ]],
            'amount_tendered' => '100000',
        ];
        $salePreview = app(PreviewSale::class)->handle($staffA, $saleInput);
        $salePosted = app(PostSale::class)->handle($staffA, 'rcpt-noti-sale-1', [
            ...$saleInput,
            'preview_token' => $salePreview['preview_token'],
        ]);
        $saleId = $salePosted['document_id'];
        $checkoutReceiptId = $salePosted['receipt_id'];
        $this->assertNotNull($checkoutReceiptId);

        // 2. staffA posts a standalone Debt Collection payment receipt (collects 60,000)
        $collectInput = [
            'site_id' => $this->siteA->id,
            'expected_shift_id' => $shiftId,
            'customer_id' => $customer->id,
            'amount_tendered' => '60000',
            'notes' => 'Thu nợ buổi chiều tại sạp A',
        ];
        $collectPreview = app(PreviewDebtCollection::class)->handle($staffA, $collectInput);
        $collectPosted = app(CollectDebt::class)->handle($staffA, 'rcpt-noti-collect-1', [
            ...$collectInput,
            'preview_token' => $collectPreview['preview_token'],
        ]);
        $debtReceiptId = $collectPosted['receipt_id'];

        // 1 sale.posted (no duplicate checkout receipt toast!) + 1 payment-receipt.posted (standalone debt collection).
        $this->assertSame(1, NotificationEvent::query()->where('type', SaleNotifications::POSTED)->count());
        $this->assertSame(1, NotificationEvent::query()->where('type', PaymentReceiptNotifications::POSTED)->count());

        // 3. Deliver all pending outbox events & pushes through FcmHttpV1PushGateway + verify Reverb broadcast events!
        Event::fake([OfficeNotificationReceived::class]);
        $sentRequests = [];
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.rcpt-token', 'expires_in' => 3600], 200),
            'https://fcm.googleapis.com/v1/projects/marketcrm-firebase-test/messages:send' => function (HttpRequest $request) use (&$sentRequests) {
                $sentRequests[] = $request->data();

                return Http::response(['name' => 'projects/marketcrm-firebase-test/messages/rcpt-'.count($sentRequests)], 200);
            },
        ]);

        $counts = app(RecoverNotificationOutbox::class)->run();
        $this->assertSame(2, $counts['events']);
        // 2 events (1 sale + 1 debt receipt) x 2 Site A managers (leaderA + admin) = 4 FCM pushes & 4 Reverb broadcasts!
        $this->assertSame(4, $counts['deliveries']);
        $this->assertCount(4, $sentRequests);

        Event::assertDispatched(OfficeNotificationReceived::class, 4);
        Event::assertDispatched(OfficeNotificationReceived::class, function (OfficeNotificationReceived $e) use ($saleId): bool {
            return $e->userId === $this->admin->id
                && $e->broadcastAs() === 'office.notification.received'
                && $e->broadcastOn()[0]->name === 'private-office.user.'.$this->admin->id
                && ($e->payload['notification']['type'] ?? null) === SaleNotifications::POSTED
                && ($e->payload['notification']['source']['route'] ?? null) === '/crm/sales/'.$saleId
                && ($e->payload['unread_count'] ?? 0) >= 1;
        });
        Event::assertDispatched(OfficeNotificationReceived::class, function (OfficeNotificationReceived $e) use ($debtReceiptId): bool {
            return $e->userId === $this->admin->id
                && ($e->payload['notification']['type'] ?? null) === PaymentReceiptNotifications::POSTED
                && ($e->payload['notification']['source']['route'] ?? null) === '/crm/payment-receipts/'.$debtReceiptId;
        });
        Event::assertNotDispatched(OfficeNotificationReceived::class, fn (OfficeNotificationReceived $e): bool => $e->userId === $leaderB->id || $e->userId === $staffA->id);

        $tokensSent = array_map(static fn (array $req): string => (string) $req['message']['token'], $sentRequests);
        $this->assertNotContains('fcm-token-staff-a', $tokensSent);
        $this->assertNotContains('fcm-token-leader-b', $tokensSent);
        $this->assertSame(2, count(array_filter($tokensSent, static fn (string $t): bool => $t === 'fcm-token-leader-a')));
        $this->assertSame(2, count(array_filter($tokensSent, static fn (string $t): bool => $t === 'fcm-token-admin')));

        // FCM payload must stay strictly non-sensitive (never expose customer name or amounts)!
        foreach ($sentRequests as $req) {
            $json = json_encode($req, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString($customer->name, $json);
            $this->assertStringNotContainsString('100000', $json);
            $this->assertStringNotContainsString('60000', $json);
        }

        // leaderA and admin see 1 sales + 1 finance notification in inbox with safe routes; leaderB sees 0!
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications?category=sales', ['Authorization' => 'Bearer '.$leaderAToken])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source.route', '/crm/sales/'.$saleId);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications?category=finance', ['Authorization' => 'Bearer '.$leaderAToken])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.source.route', '/crm/payment-receipts/'.$debtReceiptId);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications?category=sales', ['Authorization' => 'Bearer '.$adminToken])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications?category=finance', ['Authorization' => 'Bearer '.$adminToken])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications', ['Authorization' => 'Bearer '.$leaderBToken])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Verify UNREGISTERED auto-revocation end-to-end via SendPushDelivery + FcmHttpV1PushGateway!
        $this->assertSame(4, NotificationDelivery::query()->where('status', 'PROVIDER_ACCEPTED')->count());
        $this->assertSame(0, Artisan::call('crm:reconcile-cash'));
        $this->assertSame(0, Artisan::call('crm:reconcile-receivables'));
    }

    public function test_office_reverb_realtime_config_and_private_channel_auth_enforce_user_isolation(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => '991234',
            'broadcasting.connections.reverb.key' => 'reverb-public-app-key',
            'broadcasting.connections.reverb.secret' => 'reverb-super-secret-value',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'notifications.broadcast_realtime' => true,
        ]);

        // Unauthenticated requests are rejected with JSON 401.
        $this->getJson('/api/office/v1/notifications/realtime-config')->assertUnauthorized();
        $this->postJson('/api/office/v1/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => 'private-office.user.'.$this->admin->id,
        ])->assertUnauthorized();

        // Admin reads realtime config (never leaks REVERB_APP_SECRET) and authenticates own private channel.
        $this->actingAs($this->admin, 'web');
        $cfgRes = $this->getJson('/api/office/v1/notifications/realtime-config')
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.broadcaster', 'reverb')
            ->assertJsonPath('data.key', 'reverb-public-app-key')
            ->assertJsonPath('data.ws_host', '127.0.0.1')
            ->assertJsonPath('data.ws_port', 8080)
            ->assertJsonPath('data.auth_endpoint', '/api/office/v1/broadcasting/auth')
            ->assertJsonPath('data.channel', 'office.user.'.$this->admin->id)
            ->assertJsonPath('data.event', 'office.notification.received');
        $this->assertStringNotContainsString('reverb-super-secret-value', $cfgRes->getContent() ?: '');

        $authRes = $this->postJson('/api/office/v1/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => 'private-office.user.'.$this->admin->id,
        ])->assertOk();
        $this->assertIsString($authRes->json('auth'));
        $this->assertStringStartsWith('reverb-public-app-key:', (string) $authRes->json('auth'));

        // Another user cannot subscribe to Admin's private channel (403 Forbidden).
        $other = User::factory()->create(['username' => 'staff.ws.other', 'password' => 'StrongPass123!']);
        $staffRole = Role::query()->where('code', 'staff')->firstOrFail();
        $other->roles()->attach($staffRole->id);
        $other->sites()->attach($this->siteA->id);

        $this->app['auth']->forgetGuards();
        $this->actingAs($other, 'web');
        $this->postJson('/api/office/v1/broadcasting/auth', [
            'socket_id' => '12345.67890',
            'channel_name' => 'private-office.user.'.$this->admin->id,
        ])->assertForbidden();
    }

    public function test_unregistered_fcm_response_auto_revokes_push_installation(): void
    {
        $staffA = User::factory()->create(['username' => 'staff.unreg.a', 'password' => 'StrongPass123!']);
        $staffRole = Role::query()->where('code', 'staff')->firstOrFail();
        $staffA->roles()->attach($staffRole->id);
        $staffA->sites()->attach($this->siteA->id);

        $this->loginMobileAndRegisterPush($staffA, 'fcm-dead-token-999', 'android');

        $this->actingAs($this->admin, 'web')->postJson('/api/office/v1/notifications/announcements', [
            'scope_type' => 'SELECTED_USERS',
            'user_ids' => [$staffA->id],
            'title' => 'Kiểm tra thu hồi token hết hạn',
            'body' => 'Token FCM cũ sẽ tự thu hồi khi Firebase báo UNREGISTERED.',
        ], ['Idempotency-Key' => 'unreg-test-1'])->assertOk();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.unreg-token', 'expires_in' => 3600], 200),
            'https://fcm.googleapis.com/v1/projects/marketcrm-firebase-test/messages:send' => Http::response([
                'error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]],
            ], 404),
        ]);

        app(RecoverNotificationOutbox::class)->run();

        $installation = PushInstallation::query()->where('user_id', $staffA->id)->sole();
        $this->assertNotNull($installation->revoked_at);
        $this->assertSame(2, $installation->binding_version);
        $delivery = NotificationDelivery::query()->where('installation_id', $installation->id)->sole();
        $this->assertSame('FAILED', $delivery->status);
        $this->assertSame('UNREGISTERED', $delivery->error_code);
        $this->assertSame(1, NotificationInbox::query()->where('user_id', $staffA->id)->count());
        // Calling SendPushDelivery again is a no-op because delivery is FAILED and installation revoked.
        $this->assertFalse(app(SendPushDelivery::class)->send($delivery->id));
    }

    public function test_generic_fcm_404_preserves_installation_and_can_be_retried_after_configuration_is_fixed(): void
    {
        $staff = User::factory()->create(['username' => 'staff.endpoint.a', 'password' => 'StrongPass123!']);
        $staff->roles()->attach(Role::query()->where('code', 'staff')->firstOrFail()->id);
        $staff->sites()->attach($this->siteA->id);
        $this->loginMobileAndRegisterPush($staff, 'fcm-valid-token-404', 'android');

        $this->actingAs($this->admin, 'web')->postJson('/api/office/v1/notifications/announcements', [
            'scope_type' => 'SELECTED_USERS',
            'user_ids' => [$staff->id],
            'title' => 'Kiểm tra cấu hình endpoint',
            'body' => 'Lỗi đường dẫn FCM không được thu hồi token thiết bị còn hợp lệ.',
        ], ['Idempotency-Key' => 'endpoint-404-test'])->assertOk();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.endpoint-token', 'expires_in' => 3600], 200),
            'https://fcm.googleapis.com/v1/projects/marketcrm-firebase-test/messages:send' => Http::sequence()
                ->push(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested endpoint was not found.']], 404)
                ->push(['name' => 'projects/marketcrm-firebase-test/messages/recovered-endpoint'], 200),
        ]);

        $recovery = app(RecoverNotificationOutbox::class);
        $recovery->run();
        $installation = PushInstallation::query()->where('user_id', $staff->id)->sole();
        $delivery = NotificationDelivery::query()->where('installation_id', $installation->id)->sole();
        $this->assertNull($installation->revoked_at);
        $this->assertSame(1, $installation->binding_version);
        $this->assertSame('CONFIGURATION_ERROR', $delivery->status);
        $this->assertSame('CONFIGURATION_ERROR', $delivery->error_code);
        $recovery->run();
        Http::assertSentCount(2);

        $this->assertSame(1, $recovery->retryConfigurationFailures());
        $recovery->run();
        $this->assertSame('PROVIDER_ACCEPTED', $delivery->fresh()->status);
        $this->assertNull($installation->fresh()->revoked_at);
        $this->assertSame(1, $installation->fresh()->binding_version);
        $this->assertSame(1, NotificationInbox::query()->where('user_id', $staff->id)->count());
        Http::assertSentCount(3);
    }

    private function loginMobileAndRegisterPush(User $user, string $fcmToken, string $platform): string
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'username' => $user->username,
            'password' => 'StrongPass123!',
            'device_name' => 'Device '.$user->username,
            'platform' => $platform,
        ])->assertCreated();
        $device = AuthDevice::query()->findOrFail($login->json('device.id'));
        app(RegisterPushInstallation::class)->register($user, $device, (string) Str::uuid(), [
            'platform' => $platform,
            'fid' => $fcmToken,
            'permission_status' => 'authorized',
        ]);

        return (string) $login->json('access_token');
    }

    /** @return array{0: string, 1: Customer, 2: Product} */
    private function prepareCashShiftOnSiteA(): array
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->admin, 'fcm-open-save', [
            'site_id' => $this->siteA->id,
            'code' => 'OP-FCM-A',
            'opening_at' => '2026-12-01T00:00:00Z',
            'counted_total_qty' => '0',
            'count_confirmed' => true,
            'notes' => 'Khởi tạo sạp A',
            'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->admin, 'fcm-open-post', [
            'opening_balance_id' => $saved['document_id'],
            'version' => 1,
        ]);

        $product = Product::factory()->create(['code' => 'SP-FCM', 'name' => 'Cà rốt Đà Lạt']);
        $supplier = Supplier::factory()->create(['code' => 'NCC-FCM', 'name' => 'Nhà vườn FCM']);
        $customer = Customer::factory()->create(['code' => 'KH-FCM', 'name' => 'Khách sỉ Nguyễn Văn Minh', 'type' => 'WHOLESALE']);

        // Stock Site A via Admin direct receipt (50 kg)
        app(PostAdminDirectReceipt::class)->handle($this->admin, 'fcm-receipt-1', [
            'site_id' => $this->siteA->id,
            'supplier_id' => $supplier->id,
            'notes' => 'Nhập hàng chuẩn bị ca bán',
            'lines' => [[
                'product_id' => $product->id,
                'accepted_qty' => '50.000',
                'condition' => 'SELLABLE',
                'unit_cost' => '25000',
                'suggested_sale_price' => '40000',
            ]],
        ]);

        // Run stock-only cutover cycle -> activate CASH mode on Site A
        $p1 = app(CreateBusinessPeriod::class)->handle($this->admin, 'fcm-p1-create', [
            'start_date' => '2026-12-03', 'end_date' => '2026-12-04',
        ]);
        app(ActivateBusinessPeriod::class)->handle($this->admin, 'fcm-p1-act', [
            'business_period_id' => $p1['document_id'], 'version' => 1,
        ]);
        $s1 = app(OpenShift::class)->handle($this->admin, 'fcm-s1-open', [
            'site_id' => $this->siteA->id, 'business_period_id' => $p1['document_id'], 'responsible_user_id' => $this->admin->id,
        ]);
        $legacyShift = Shift::query()->findOrFail($s1['document_id']);
        $c1 = app(BeginStockCount::class)->handle($this->admin, 'fcm-c1-begin', [
            'site_id' => $this->siteA->id, 'expected_shift_id' => $legacyShift->id, 'version' => $legacyShift->version,
        ]);
        $count = StockCount::query()->with('lines')->findOrFail($c1['document_id']);
        $adjReason = Reason::factory()->create(['type' => 'ADJUSTMENT']);
        $wasteReason = Reason::factory()->create(['type' => 'WASTE']);
        app(SaveStockCount::class)->handle($this->admin, $count->id, 'fcm-c1-save', [
            'version' => $count->version,
            'lines' => $count->lines->map(static fn ($l): array => [
                'id' => $l->id,
                'actual_qty' => $l->book_qty,
                'new_waste_qty' => '0',
                'adjustment_reason_id' => $adjReason->id,
                'waste_reason_id' => $wasteReason->id,
            ])->all(),
        ]);
        $count->refresh();
        app(SubmitStockCount::class)->handle($this->admin, $count->id, 'fcm-c1-submit', ['version' => $count->version]);
        $count->refresh();
        app(ApproveStockCount::class)->handle($this->admin, $count->id, 'fcm-c1-approve', ['version' => $count->version]);
        $count->refresh();
        app(CloseShift::class)->handle($this->admin, $legacyShift->id, 'fcm-s1-close', [
            'stock_count_id' => $count->id,
            'stock_count_version' => $count->version,
            'version' => $legacyShift->fresh()->version,
        ]);
        app(CloseBusinessPeriod::class)->handle($this->admin, 'fcm-p1-close', [
            'business_period_id' => $p1['document_id'], 'version' => 2,
        ]);

        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $legacyShift->id)->sole();
        $now = $this->clock->now();
        $batch = ReceivableCutoverBatch::query()->create([
            'site_id' => $this->siteA->id,
            'code' => 'CUTOVER-FCM-A',
            'state' => 'LEGACY_FROZEN',
            'version' => 1,
            'proposed_cutoff_at' => $now,
            'final_cutoff_at' => $now,
            'legacy_shift_id' => $legacyShift->id,
            'legacy_business_period_id' => $snapshot->business_period_id,
            'legacy_close_snapshot_id' => $snapshot->id,
            'legacy_basis_fingerprint' => $snapshot->snapshot_fingerprint,
            'source_note' => 'Chuyển sổ test FCM',
            'created_by' => $this->admin->id,
            'frozen_by' => $this->admin->id,
            'frozen_at' => $now,
        ]);
        SitePaymentSetting::query()->create([
            'site_id' => $this->siteA->id,
            'enabled' => false,
            'cutover_batch_id' => $batch->id,
            'version' => 1,
        ]);
        app(PostOpeningReceivable::class)->handle($this->admin, 'fcm-open-rec', [
            'customer_id' => $customer->id,
            'site_id' => $this->siteA->id,
            'version' => 0,
            'cutover_batch_id' => $batch->id,
            'batch_version' => $batch->version,
            'cutoff_at' => $batch->final_cutoff_at->format('Y-m-d\TH:i:s.u\Z'),
            'legacy_basis_fingerprint' => $batch->legacy_basis_fingerprint,
            'opening_amount' => '200000',
            'code' => 'OPENING-FCM-A',
            'source_note' => 'Đối chiếu nợ đầu 200.000đ',
        ]);

        $p2 = app(CreateBusinessPeriod::class)->handle($this->admin, 'fcm-p2-create', [
            'start_date' => '2026-12-04', 'end_date' => '2026-12-05',
        ]);
        app(ActivateBusinessPeriod::class)->handle($this->admin, 'fcm-p2-act', [
            'business_period_id' => $p2['document_id'], 'version' => 1,
        ]);
        $period2 = BusinessPeriod::query()->findOrFail($p2['document_id']);
        $epoch = (string) Str::uuid();
        $batch->getConnection()->transaction(function () use ($batch, $epoch, $now, $period2): void {
            $batch->fill([
                'state' => 'ACTIVE',
                'version' => $batch->version + 1,
                'activation_epoch_id' => $epoch,
                'activated_by' => $this->admin->id,
                'activated_at' => $now,
                'effective_business_period_id' => $period2->id,
            ])->save();
            SitePaymentSetting::query()->where('site_id', $this->siteA->id)->firstOrFail()->fill([
                'enabled' => true,
                'activation_epoch_id' => $epoch,
                'activated_by' => $this->admin->id,
                'activated_at' => $now,
                'version' => 2,
            ])->save();
        });

        $source = app(ConfirmCashSource::class)->handle($this->admin, 'fcm-cash-src', [
            'site_id' => $this->siteA->id,
            'code' => 'CS-FCM-A-01',
            'confirmed_amount' => '500000',
            'giver_id' => $this->admin->id,
            'receiver_id' => $this->admin->id,
            'evidence_note' => 'Tiền đầu ca sạp A',
        ]);
        $s2 = app(OpenShift::class)->handle($this->admin, 'fcm-s2-open', [
            'site_id' => $this->siteA->id,
            'business_period_id' => $period2->id,
            'responsible_user_id' => $this->admin->id,
            'opening' => [
                'opening_amount' => '500000',
                'cash_source_ids' => [$source['document_id']],
            ],
        ]);

        return [$s2['document_id'], $customer, $product];
    }

    /** @return array{0: string, 1: string} */
    private function generateEphemeralRsaKeypair(): array
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        // Locate openssl.cnf on Windows if default config is unavailable.
        foreach ([
            dirname(PHP_BINARY).'/extras/ssl/openssl.cnf',
            dirname(PHP_BINARY).'/openssl.cnf',
        ] as $candidate) {
            if (is_file($candidate)) {
                $config['config'] = $candidate;
                break;
            }
        }
        $resource = openssl_pkey_new($config);
        $this->assertNotFalse($resource, 'OpenSSL RSA keypair generation failed.');
        $privatePem = '';
        $this->assertTrue(openssl_pkey_export($resource, $privatePem, null, $config));
        $details = openssl_pkey_get_details($resource);
        $this->assertIsArray($details);

        return [$privatePem, (string) $details['key']];
    }
}

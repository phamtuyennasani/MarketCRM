<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Web;

use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\OpeningReceivable;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Payments\Checkout\CheckoutCommandTestCase;
use Tests\Unit\Shared\FrozenClock;

/** ST019 metadata writers and read-only financial profiles; fixtures use public native commands. */
final class CustomerProfilePageTest extends CheckoutCommandTestCase
{
    private const OPERATION = 'catalog.customers.save';

    private User $manager;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutVite();
        $this->manager = $this->viewer(['customers.manage']);
    }

    public function test_metadata_is_shared_without_automatic_selection_and_financial_grants_are_independent(): void
    {
        $retail = $this->catalogCustomer(['code' => 'RETAIL-ST019', 'type' => 'RETAIL', 'notes' => 'Ghi chú hồ sơ gốc']);
        $this->get('/crm/customers/create')->assertRedirect('/login');
        $this->getJson('/crm/customers/profile-data')->assertUnauthorized();
        $this->actingAs($this->manager, 'web');
        $this->assertSame(0, $this->manager->sites()->count());
        $this->assertSame(['customers.manage'], $this->manager->roles()->sole()->permissions()->pluck('permissions.code')->all());
        $this->get('/crm/customers/create')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Crm/CustomerProfile')->where('isCreate', true)->where('canManageCustomers', true)->where('user.id', $this->manager->id));
        $this->get('/crm/customers/'.$retail->id)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('initialFilters.customer_id', $retail->id));
        $none = $this->data();
        $this->assertNull($none['customer']);
        $this->assertSame('NO_CUSTOMER', $none['debt']['reason']);
        $read = $this->data(['customer_id' => strtoupper($retail->id)]);
        $this->assertSame($retail->id, $read['customer']['id']);
        $this->assertSame('RETAIL', $read['customer']['type']);
        $this->assertSame('Ghi chú hồ sơ gốc', $read['customer']['notes']);
        $this->assertSame([], $read['scope']['site_ids']);
        $this->assertNull($read['debt']['total']['amount']);
        $this->assertSame('NO_FINANCIAL_PERMISSION', $read['ledger']['reason']);
        $reader = $this->viewer(['customers.view'], [$this->site]);
        $this->actingAs($reader, 'web');
        $read = $this->data(['customer_id' => $retail->id]);
        $this->assertFalse($read['capabilities']['manage']);
        $this->assertSame('NO_PERMISSION', $read['debt']['rows'][0]['initialization_status']);
        $this->assertNull($read['debt']['rows'][0]['account_id']);
        $this->assertNull($read['debt']['rows'][0]['current_debt']);
        $this->get('/crm/customers/create')->assertForbidden();
        $this->postJson('/crm/customers/save-intent', $this->intent())->assertForbidden();
        $this->site->forceFill(['is_active' => false])->save();
        $this->getJson($this->dataUrl(['customer_id' => $retail->id]))->assertOk();
        foreach ([['ledger_page' => 0], ['ledger_page' => '1.5'], ['ledger_page' => ['1']], ['ledger_page' => 1000001],
            ['customer_id' => 'bad'], ['site_id' => 'bad'], ['search' => 'not a profile filter'], ['per_page' => 20]] as $bad) {
            $this->getJson($this->dataUrl($bad))->assertUnprocessable();
        }
        $this->getJson($this->dataUrl(['customer_id' => (string) Str::uuid()]))->assertNotFound();
        $other = Site::factory()->create();
        $this->getJson($this->dataUrl(['site_id' => $other->id]))->assertNotFound();
        $reader->sites()->detach();
        $this->getJson('/crm/customers/profile-data')->assertForbidden();
        foreach (['payments.view', 'identity.manage', 'catalog.manage', 'customers.create'] as $permission) {
            $this->actingAs($this->viewer([$permission], [$this->site]), 'web')->getJson('/crm/customers/profile-data')->assertForbidden();
        }
    }

    public function test_native_ready_zero_unknown_known_subtotal_retail_and_paged_source_proven_ledger_remain_readonly(): void
    {
        $zero = $this->financialFixture();
        $retailResult = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            $this->body(['code' => 'PROFILE-RETAIL-ZERO', 'phone' => null, 'type' => 'RETAIL']), 'st019-retail-zero', siteId: $this->site->id);
        $this->actingAs($this->actor, 'web');
        $retail = $this->data(['customer_id' => $retailResult['document_id'], 'site_id' => $this->site->id]);
        $this->assertSame('RETAIL', $retail['customer']['type']);
        $this->assertTrue($retail['debt']['total']['complete']);
        $this->assertSame('0', $retail['debt']['total']['amount']);
        $this->assertTrue($retail['ledger']['available']);
        $this->assertSame([], $retail['ledger']['rows']);
        $this->assertSame('0', $this->data(['customer_id' => $zero->id])['debt']['total']['amount']);
        $unknown = $this->catalogCustomer(['code' => 'PROFILE-GLOBAL-UNKNOWN', 'phone' => null]);
        $unknownData = $this->data(['customer_id' => $unknown->id]);
        $this->assertSame('NOT_INITIALIZED_AT_AS_OF', $unknownData['debt']['rows'][0]['initialization_status']);
        $this->assertNull($unknownData['debt']['total']['known_subtotal']);
        $this->assertSame('NO_INITIALIZED_ACCOUNTS', $unknownData['ledger']['reason']);
        $other = Site::factory()->create(['code' => 'PROFILE-OTHER']);
        $this->actor->sites()->attach($other);
        $before = $this->rowDigests();
        $data = $this->data(['customer_id' => $this->customer->id]);
        $this->assertSame($before, $this->rowDigests());
        $this->assertNull($data['debt']['total']['amount']);
        $this->assertFalse($data['debt']['total']['complete']);
        $this->assertSame('540000', $data['debt']['total']['known_subtotal']);
        $this->assertSame([1, 1, 0], array_map(fn ($k) => $data['debt']['total'][$k], ['known_site_count', 'unknown_site_count', 'unavailable_site_count']));
        $this->assertTrue($data['ledger']['available']);
        $this->assertFalse($data['ledger']['complete']);
        $this->assertGreaterThanOrEqual(5, count($data['ledger']['rows']));
        foreach ($data['ledger']['rows'] as $line) {
            $this->assertCount(10, $line);
            $this->assertSame($this->site->id, $line['site']['id']);
            $this->assertNull($line['document_url']);
            foreach (['actor', 'note', 'balance_before', 'balance_after', 'sequence'] as $hidden) {
                $this->assertArrayNotHasKey($hidden, $line);
            }
        }
        foreach (['customers.view', 'customers.manage'] as $metadataPermission) {
            $noDebt = $this->viewer([$metadataPermission], [$this->site, $other]);
            $this->actingAs($noDebt, 'web');
            $masked = $this->data(['customer_id' => $this->customer->id]);
            $this->assertSame(2, $masked['debt']['total']['unavailable_site_count']);
            foreach ($masked['debt']['rows'] as $r) {
                $this->assertSame('NO_PERMISSION', $r['initialization_status']);
                $this->assertNull($r['account_id']);
                $this->assertNull($r['current_debt']);
            }
            $this->assertSame([], $masked['ledger']['rows']);
        }
        $onlyOther = $this->viewer(['customers.view', 'payments.view'], [$other]);
        $this->actingAs($onlyOther, 'web');
        $scoped = $this->data(['customer_id' => $this->customer->id]);
        $this->assertSame(1, $scoped['debt']['total']['unknown_site_count']);
        $this->assertNull($scoped['debt']['total']['known_subtotal']);
        $this->assertSame([], $scoped['ledger']['rows']);
        $this->getJson($this->dataUrl(['customer_id' => $this->customer->id, 'site_id' => $this->site->id]))->assertNotFound();
        $this->actingAs($this->actor, 'web');
        foreach (range(1, 16) as $n) {
            $this->adjust('1', 'st019-page-adjust-'.$n);
        }
        $first = $this->data(['customer_id' => $this->customer->id, 'site_id' => $this->site->id]);
        $second = $this->data(['customer_id' => $this->customer->id, 'site_id' => $this->site->id, 'ledger_page' => 2]);
        $this->assertCount(20, $first['ledger']['rows']);
        $this->assertSame(2, $second['ledger']['pagination']['page']);
        $this->assertSame([], array_intersect(array_column($first['ledger']['rows'], 'id'), array_column($second['ledger']['rows'], 'id')));
        $this->assertSame('540016', $first['debt']['total']['amount']);
        // A real future-completed native payment is valid history, but is not
        // part of this earlier as_of ledger/current-debt prefix.
        $capturedClock = app(Clock::class);
        app()->instance(Clock::class, new FrozenClock($capturedClock->now()->modify('+1 second')));
        try {
            $futureReceipt = $this->collect('1', 'st019-future-logical-payment');
        } finally {
            app()->instance(Clock::class, $capturedClock);
        }
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
        $atEarlierCutoff = $this->data(['customer_id' => $this->customer->id, 'site_id' => $this->site->id]);
        $this->assertSame('540016', $atEarlierCutoff['debt']['total']['amount']);
        $this->assertSame($first['ledger']['pagination']['total'], $atEarlierCutoff['ledger']['pagination']['total']);
        $this->assertNotContains($futureReceipt['document_id'], array_column($atEarlierCutoff['ledger']['rows'], 'source_id'));
        $opening = OpeningReceivable::query()->where('customer_id', $this->customer->id)->sole();
        $originalAmount = $opening->opening_amount;
        // Explicit source-corruption fault; no native writer permits changing posted history.
        DB::table('opening_receivables')->where('id', $opening->id)->update(['opening_amount' => '1000001']);
        $this->getJson($this->dataUrl(['customer_id' => $this->customer->id]))->assertConflict()->assertJsonMissingPath('debt.total.amount');
        DB::table('opening_receivables')->where('id', $opening->id)->update(['opening_amount' => $originalAmount]);
        $this->assertSame('540016', $this->data(['customer_id' => $this->customer->id, 'site_id' => $this->site->id])['debt']['total']['amount']);
        $financialReader = $this->viewer(['customers.view', 'payments.view'], [$this->site]);
        $this->actingAs($financialReader, 'web');
        $readerRole = $financialReader->roles()->sole();
        $paymentView = Permission::query()->where('code', 'payments.view')->sole()->id;
        $revokeDebt = true;
        DB::listen(function (QueryExecuted $event) use ($readerRole, $paymentView, &$revokeDebt): void {
            if ($revokeDebt && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'receivable_entries')) {
                $revokeDebt = false;
                $readerRole->permissions()->detach($paymentView);
            }
        });
        $masked = $this->getJson($this->dataUrl(['customer_id' => $this->customer->id]))->assertForbidden();
        $this->assertFalse($revokeDebt);
        $this->assertStringNotContainsString('540016', $masked->getContent());
    }

    public function test_readonly_prepare_freezes_exact_native_fields_actual_boolean_consent_and_no_financial_context(): void
    {
        $this->actingAs($this->manager, 'web');
        $before = $this->rowDigests();
        $prepared = $this->prepare(['code' => '  kh-01 ', 'name' => "  Khách / Đà\u{2028}Nẵng\u{2029}A  ",
            'phone' => ' +84 (90) 123-456 ', 'address' => ' ', 'notes' => '', 'type' => 'RETAIL', 'is_active' => false]);
        $expected = ['code' => 'KH-01', 'name' => "Khách / Đà\u{2028}Nẵng\u{2029}A", 'phone' => '+84 (90) 123-456',
            'address' => null, 'notes' => null, 'type' => 'RETAIL', 'is_active' => false, 'confirm_duplicate_phone' => false];
        $this->assertSame($expected, $prepared['body']);
        $this->assertCount(7, $prepared);
        $this->assertSame($this->nativeHash(null, $expected), $prepared['input_hash']);
        $confirmed = $this->prepare([...$expected, 'confirm_duplicate_phone' => true]);
        $this->assertNotSame($prepared['input_hash'], $confirmed['input_hash']);
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('12', $this->prepare(['phone' => '12'])['body']['phone']);
        foreach ([['code' => str_repeat('A', 41)], ['name' => str_repeat('n', 201)], ['phone' => 'letters'], ['phone' => str_repeat('1', 33)],
            ['address' => str_repeat('a', 501)], ['notes' => str_repeat('n', 5001)], ['type' => 'other'], ['customer_type' => 'RETAIL'],
            ['contact' => 'not native'], ['site_id' => null], ['current_debt' => '0'], ['is_active' => '1'], ['confirm_duplicate_phone' => '1'], ['version' => 1]] as $bad) {
            $this->postJson('/crm/customers/save-intent', $this->intent($bad))->assertUnprocessable();
        }
        $missing = $this->intent();
        unset($missing['body']['confirm_duplicate_phone']);
        $this->postJson('/crm/customers/save-intent', $missing)->assertUnprocessable();
        $this->postJson('/crm/customers/save-intent', [...$this->intent(), 'schema' => '1'])->assertUnprocessable();
        $ack = $this->write($prepared, 'st019-canonical')->assertOk()->json();
        $this->assertSame($prepared['input_hash'], $this->claim('st019-canonical')->payload_hash);
        $this->write($this->prepare(['code' => 'KH-01']), 'st019-native-code-conflict')->assertUnprocessable();
        $future = $this->prepare(['version' => 4294967295], 'update', strtoupper($ack['document_id']));
        $this->assertSame($ack['document_id'], $future['target_id']);
        $this->write($future, 'st019-native-version')->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT');
        foreach (['1', true, 0, 4294967296] as $version) {
            $this->postJson('/crm/customers/save-intent', $this->intent(['version' => $version], 'update', $ack['document_id']))->assertUnprocessable();
        }
        foreach (['customer_site_accounts', 'customer_financial_provenance', 'receivable_entries', 'opening_receivables', 'cash_events', 'stock_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_native_global_create_duplicate_confirmation_update_and_replay_never_initialize_financial_accounts(): void
    {
        $this->actingAs($this->manager, 'web');
        $create = $this->prepare();
        $first = $this->write($create, 'st019-native-create')->assertOk()->json();
        $this->assertCount(8, $first);
        $this->assertNull($first['site_id']);
        $this->assertEntry($first['entry'], $create['body'], 1);
        $duplicate = $this->prepare(['code' => 'KH-OTHER', 'phone' => '+84 901234567']);
        $this->write($duplicate, 'st019-duplicate-false')->assertConflict()->assertJsonPath('code', 'CUSTOMER_PHONE_DUPLICATE')
            ->assertJsonPath('details.duplicate_count', 1)->assertJsonPath('details.duplicates.0.id', $first['document_id']);
        $this->assertSame(0, RequestResult::query()->where('request_key', 'st019-duplicate-false')->count());
        $confirmed = $this->prepare(['code' => 'KH-OTHER', 'phone' => '+84 901234567', 'confirm_duplicate_phone' => true]);
        $this->assertNotSame($duplicate['input_hash'], $confirmed['input_hash']);
        $secondCustomer = $this->write($confirmed, 'st019-explicit-consent')->assertOk()->json();
        $this->recover($confirmed, 'st019-explicit-consent')->assertOk()->assertExactJson($secondCustomer);
        $this->getJson($this->recoveryUrl($confirmed, 'st019-explicit-consent', ['confirm_duplicate_phone' => '0']))->assertNotFound();
        $edit = $this->prepare(['type' => 'RETAIL', 'is_active' => false, 'phone' => null, 'notes' => null, 'version' => 1], 'update', $first['document_id']);
        $updated = $this->write($edit, 'st019-native-update')->assertOk()->json();
        $this->assertSame('INACTIVE', $updated['status']);
        $this->assertSame('RETAIL', $updated['entry']['type']);
        $this->write($create, 'st019-native-create')->assertOk()->assertExactJson($first);
        $this->write($edit, 'st019-native-update')->assertOk()->assertExactJson($updated);
        $this->write($edit, 'st019-native-stale')->assertConflict()->assertJsonPath('code', 'CATALOG_VERSION_CONFLICT')->assertJsonPath('details.current.version', 2);
        $this->write([...$edit, 'body' => [...$edit['body'], 'name' => 'Khác']], 'st019-native-update')->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $replacement = $this->putJson('/api/office/v1/customers/'.$first['document_id'], ['code' => $first['entry']['code'], 'name' => 'Native replacement', 'version' => 2], ['Idempotency-Key' => 'st019-replace'])->assertOk()->json();
        foreach (['phone', 'address', 'notes'] as $field) {
            $this->assertNull($replacement['entry'][$field]);
        }
        $this->assertSame('WHOLESALE', $replacement['entry']['type']);
        $this->assertSame(3, $replacement['version']);
        foreach (['customer_site_accounts', 'customer_financial_provenance', 'receivable_entries', 'stock_events', 'cash_events', 'sales', 'opening_receivables'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->getJson('/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'st019-native-create']))->assertUnprocessable();
    }

    public function test_original_pii_entry_and_native_hash_recover_both_original_acks_after_later_edits(): void
    {
        $this->actingAs($this->manager, 'web');
        $create = $this->prepare(['phone' => '+84 901-111-111', 'address' => 'Địa chỉ A', 'type' => 'WHOLESALE', 'notes' => 'Ghi chú A']);
        $first = $this->write($create, 'st019-original-create')->assertOk()->json();
        $id = $first['document_id'];
        $edit = $this->prepare(['name' => 'KH B', 'phone' => '+84 902-222-222', 'address' => 'Địa chỉ B', 'type' => 'RETAIL',
            'notes' => 'Ghi chú B', 'is_active' => false, 'version' => 1], 'update', $id);
        $second = $this->write($edit, 'st019-original-edit')->assertOk()->json();
        $this->write($this->prepare(['name' => 'KH C hiện tại', 'phone' => '+84 903-333-333', 'version' => 2], 'update', $id), 'st019-later')->assertOk();
        $this->recover($create, 'st019-original-create')->assertOk()->assertExactJson($first);
        $this->recover($edit, 'st019-original-edit')->assertOk()->assertExactJson($second);
        $this->assertSame('KH C hiện tại', $this->data(['customer_id' => $id])['customer']['name']);
        $saved = AuditLog::query()->where('action', 'catalog.customers.saved')->where('request_key', 'st019-original-edit')->sole();
        $this->assertSame('[REDACTED]', $saved->after_data['phone']);
        $this->assertSame('[REDACTED]', $saved->after_data['address']);
        $this->assertSame('RETAIL', $saved->after_data['type']);
        $claim = $this->claim('st019-original-edit');
        $original = $claim->result_payload;
        $this->assertSame('+84 902-222-222', $original['entry']['phone']);
        // Still a syntactically valid phone and redacted audit. Only the original input binding proves it.
        $claim->forceFill(['result_payload' => [...$original, 'entry' => [...$original['entry'], 'phone' => '+84 909-999-999']]])->save();
        $this->recover($edit, 'st019-original-edit')->assertNotFound();
        $claim->forceFill(['result_payload' => $original])->save();
        foreach ([[...$original, 'status' => 'ACTIVE'], [...$original, 'version' => '2'], [...$original, 'posted_at' => '2026-02-30T08:00:00.123456Z'],
            [...$original, 'posted_at' => '2000-01-01T08:00:00.123456Z'],
            [...$original, 'posted_at' => '2026-12-07T08:00:00Z'], [...$original, 'entry' => [...$original['entry'], 'version' => 3]]] as $invalid) {
            $claim->forceFill(['result_payload' => $invalid])->save();
            $this->recover($edit, 'st019-original-edit')->assertNotFound();
        }
        $claim->forceFill(['result_payload' => $original])->save();
        $this->recover($edit, 'st019-original-edit')->assertOk()->assertExactJson($second);
        $this->assertSame(3, Customer::query()->findOrFail($id)->version);

        // A frozen clock alone cannot detect an incorrect equality requirement.
        // Use deterministic distinct native instants, not wall-clock timing.
        $previousClock = app(Clock::class);
        app()->instance(Clock::class, new class implements Clock
        {
            private DateTimeImmutable $instant;

            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-12-07T08:00:01.000000Z');
            }

            public function now(): DateTimeImmutable
            {
                $current = $this->instant;
                $this->instant = $this->instant->modify('+1 microsecond');

                return $current;
            }
        });
        // HTTP route controllers retain injected services between test requests.
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
        try {
            $unequal = $this->prepare(['code' => 'UNEQUAL-CLOCK']);
            $unequalAck = $this->write($unequal, 'st019-unequal-clock')->assertOk()->json();
            $savedAt = AuditLog::query()->where('request_key', 'st019-unequal-clock')->where('action', 'catalog.customers.saved')->sole()->recorded_at;
            $postedAt = new DateTimeImmutable($unequalAck['posted_at']);
            $claimedAt = $this->claim('st019-unequal-clock')->posted_at;
            $completedAt = AuditLog::query()->where('request_key', 'st019-unequal-clock')->where('action', 'command.completed')->sole()->recorded_at;
            $this->assertTrue($savedAt < $postedAt && $postedAt < $claimedAt && $claimedAt < $completedAt,
                'The positive proof must exercise four strictly ordered, unequal microsecond instants.');
            $this->recover($unequal, 'st019-unequal-clock')->assertOk()->assertExactJson($unequalAck);
        } finally {
            app()->instance(Clock::class, $previousClock);
            foreach (app('router')->getRoutes() as $route) {
                $route->flushController();
            }
        }
    }

    public function test_recovery_requires_owned_global_claim_exact_two_safe_audits_and_keeps_pending_missing_conflict_distinct_without_pii(): void
    {
        $this->actingAs($this->manager, 'web');
        $create = $this->prepare();
        $this->recover($create, 'st019-pending')->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND')->assertJsonMissingPath('entry');
        $pending = RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st019-pending',
            'actor_user_id' => $this->manager->id, 'site_id' => null, 'payload_hash' => $create['input_hash']]);
        $this->recover($create, 'st019-pending')->assertStatus(202)->assertExactJson(['operation' => self::OPERATION,
            'request_key' => 'st019-pending', 'site_id' => null, 'status' => 'PROCESSING']);
        $pending->forceFill(['payload_hash' => str_repeat('b', 64)])->save();
        $this->recover($create, 'st019-pending')->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT')->assertJsonMissingPath('entry');
        $pending->forceFill(['payload_hash' => $create['input_hash'], 'result_reference' => (string) Str::uuid()])->save();
        $this->recover($create, 'st019-pending')->assertNotFound();
        $ack = $this->write($create, 'st019-audited-create')->assertOk()->json();
        $edit = $this->prepare(['name' => 'KH audit update', 'version' => 1], 'update', $ack['document_id']);
        $second = $this->write($edit, 'st019-audited-update')->assertOk()->json();
        $saved = AuditLog::query()->where('action', 'catalog.customers.saved')->where('request_key', 'st019-audited-update')->sole();
        $before = $saved->before_data;
        $after = $saved->after_data;
        $saved->forceFill(['before_data' => [...$before, 'version' => '1']])->save();
        $this->recover($edit, 'st019-audited-update')->assertNotFound();
        $saved->forceFill(['before_data' => $before, 'after_data' => [...$after, 'name' => 'Sai liên kết audit']])->save();
        $this->recover($edit, 'st019-audited-update')->assertNotFound();
        $saved->forceFill(['after_data' => $after])->save();
        $done = AuditLog::query()->where('action', 'command.completed')->where('request_key', 'st019-audited-update')->sole();
        $extra = $done->replicate();
        $extra->id = (string) Str::uuid();
        $extra->save();
        $this->recover($edit, 'st019-audited-update')->assertNotFound();
        $extra->delete();
        $this->recover($edit, 'st019-audited-update')->assertOk()->assertExactJson($second);
        $claim = $this->claim('st019-audited-update');
        $site = Site::factory()->create();
        $claim->forceFill(['site_id' => $site->id])->save();
        $this->recover($edit, 'st019-audited-update')->assertNotFound();
        $claim->forceFill(['site_id' => null])->save();
        $this->actingAs($this->viewer(['customers.manage']), 'web');
        $this->recover($edit, 'st019-audited-update')->assertNotFound()->assertJsonMissingPath('entry');
        $this->actingAs($this->manager, 'web');
        foreach (['site_id', 'operation', 'unknown'] as $key) {
            $this->getJson($this->recoveryUrl($create, 'st019-audited-create', [$key => 'unsupported']))->assertUnprocessable();
        }
        $this->getJson($this->recoveryUrl($create, 'st019-audited-create', ['target_id' => $ack['document_id']]))->assertUnprocessable();
        foreach (['false', 'true', '01', '2', ['1']] as $badFlag) {
            $this->getJson($this->recoveryUrl($create, 'st019-audited-create', ['confirm_duplicate_phone' => $badFlag]))->assertUnprocessable();
        }
        $missingFlag = ['request_key' => 'st019-audited-create', 'mode' => 'create', 'expected_input_hash' => $create['input_hash']];
        $this->getJson('/crm/customers/save-result?'.http_build_query($missingFlag))->assertUnprocessable();
        $this->recover($edit, 'st019-audited-update')->assertOk()->assertExactJson($second);
    }

    public function test_result_read_survives_manage_revocation_only_with_current_native_assigned_read_permission(): void
    {
        $site = Site::factory()->create(['is_active' => false]);
        $this->manager->sites()->attach($site);
        $this->actingAs($this->manager, 'web');
        $create = $this->prepare();
        $ack = $this->write($create, 'st019-readable-original')->assertOk()->json();
        $role = $this->manager->roles()->sole();
        $role->permissions()->sync(Permission::query()->where('code', 'customers.view')->pluck('id'));
        $this->assertFalse($this->data()['capabilities']['manage']);
        $this->recover($create, 'st019-readable-original')->assertOk()->assertExactJson($ack);
        $this->write($create, 'st019-readable-original')->assertOk()->assertExactJson($ack);
        $this->write($create, 'st019-new-disallowed')->assertForbidden();
        $this->postJson('/crm/customers/save-intent', $this->intent())->assertForbidden();
        $this->manager->sites()->detach();
        $this->recover($create, 'st019-readable-original')->assertForbidden()->assertJsonMissingPath('entry');
        $this->manager->sites()->attach($site);
        $this->manager->forceFill(['is_active' => false])->save();
        $this->recover($create, 'st019-readable-original')->assertForbidden();
        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_snapshot_and_final_fresh_authorization_cover_customer_metadata_and_every_result_state(): void
    {
        $customer = $this->catalogCustomer(['name' => 'KH trước snapshot', 'phone' => '0901000001']);
        $this->actingAs($this->manager, 'web');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use ($customer, &$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `customers`')) {
                $changed = true;
                $this->nativeEdit($customer, ['name' => 'KH sau snapshot', 'phone' => '0902000002'], 'st019-during-snapshot');
            }
        });
        $first = $this->data(['customer_id' => $customer->id]);
        $this->assertTrue($changed);
        $this->assertSame('KH trước snapshot', $first['customer']['name']);
        $this->assertSame(1, $first['customer']['version']);
        $this->assertSame('0901000001', $first['customer']['phone']);
        $second = $this->data(['customer_id' => $customer->id]);
        $this->assertSame('KH sau snapshot', $second['customer']['name']);
        $this->assertSame(2, $second['customer']['version']);
        $role = $this->manager->roles()->sole();
        $manage = Permission::query()->where('code', 'customers.manage')->sole()->id;
        $revoke = true;
        DB::listen(function (QueryExecuted $event) use ($role, $manage, &$revoke): void {
            if ($revoke && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `customers`')) {
                $revoke = false;
                $role->permissions()->detach($manage);
            }
        });
        $response = $this->getJson($this->dataUrl(['customer_id' => $customer->id]))->assertForbidden();
        $this->assertStringNotContainsString('0902000002', $response->getContent());
        $role->permissions()->attach($manage);
        $prepared = $this->prepare(['code' => 'CURRENT-RESULT']);
        $this->write($prepared, 'st019-current-result')->assertOk();
        $recoveryRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $manage, &$recoveryRevoked): void {
            if (! $recoveryRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $recoveryRevoked = true;
                $role->permissions()->detach($manage);
            }
        });
        $this->recover($prepared, 'st019-current-result')->assertForbidden()->assertJsonMissingPath('entry');
        $this->assertTrue($recoveryRevoked);
        $role->permissions()->attach($manage);
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => 'st019-current-pending',
            'actor_user_id' => $this->manager->id, 'site_id' => null, 'payload_hash' => $prepared['input_hash']]);
        $pendingRevoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $manage, &$pendingRevoked): void {
            if (! $pendingRevoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $pendingRevoked = true;
                $role->permissions()->detach($manage);
            }
        });
        $this->recover($prepared, 'st019-current-pending')->assertForbidden()->assertJsonMissingPath('entry');
        $this->assertTrue($pendingRevoked);
    }

    /** @return Customer A proven new-customer zero at the observed active site. */
    private function financialFixture(): Customer
    {
        $this->prepareCheckout('1000000');
        $sale = Sale::query()->findOrFail($this->checkout('250000', 'st019-financial-credit-sale')['document_id']);
        $this->postSale($this->confirmCheckout($this->checkoutInput('600000', 'WHOLESALE', '5', '40000')), 'st019-financial-checkout-collection');
        $this->collect('200000', 'st019-financial-standalone-collection');
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $return = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách trả một kg hàng đã mua',
            'lines' => [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE']]];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $return);
        app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'st019-financial-return-offset', [...$return, 'preview_token' => $preview['preview_token']]);
        $account = $this->account();
        app(PostReceivableAdjustment::class)->handle($this->actor, 'st019-financial-signed-adjustment', ['site_id' => $this->site->id,
            'account_id' => $account->id, 'version' => $account->version, 'expected_shift_id' => $this->shift,
            'code' => 'CUSTOMER-ADJUSTMENT', 'signed_amount' => '30000', 'reason' => 'Điều chỉnh đã được đối chiếu', 'source_reference' => 'Biên bản điều chỉnh công nợ']);
        $saved = app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            ['code' => 'ST019-ZERO', 'name' => 'Khách mới số dư đã xác minh bằng không', 'phone' => '+84912345678', 'type' => 'WHOLESALE'],
            'st019-financial-native-zero', siteId: $this->site->id);

        return Customer::query()->findOrFail($saved['document_id']);
    }

    /** Public native cutover commands replace OpeningTestCase's metadata-only setup. */
    protected function frozen(): void
    {
        $this->stock(['8', '30']);
        $prepared = app(PrepareCutover::class)->handle($this->actor, 'st019-financial-cutover-prepare', ['site_id' => $this->site->id,
            'code' => 'CUSTOMER-CUTOVER', 'proposed_cutoff_at' => '2026-12-02T09:00:00.000001Z', 'source_note' => 'Đối chiếu số dư cũ trước chuyển sổ']);
        $this->batch = ReceivableCutoverBatch::query()->findOrFail($prepared['document_id']);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        app(FreezeLegacy::class)->handle($this->actor, 'st019-financial-cutover-freeze', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'legacy_shift_id' => $snapshot->shift_id, 'legacy_close_snapshot_id' => $snapshot->id, 'expected_basis_fingerprint' => $snapshot->snapshot_fingerprint]);
        $this->batch->refresh();
    }

    protected function activateFixture(): void
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'st019-financial-financial-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'st019-financial-financial-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        app(ActivateCutover::class)->handle($this->actor, 'st019-financial-cutover-activate', ['site_id' => $this->site->id,
            'cutover_batch_id' => $this->batch->id, 'expected_batch_version' => $this->batch->version,
            'expected_setting_version' => SitePaymentSetting::query()->whereKey($this->site->id)->sole()->version,
            'effective_business_period_id' => $period['document_id'], 'expected_basis_fingerprint' => $this->batch->legacy_basis_fingerprint]);
        $this->batch->refresh();
        config(['payments.enabled' => true]);
    }

    /** @param list<string> $sourceIds */
    protected function openCash(string $amount = '0', array $sourceIds = [], string $key = 'cash-open-one'): CashSession
    {
        $opened = app(OpenShift::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'business_period_id' => $this->batch->effective_business_period_id,
            'opening' => ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]]);

        return CashSession::query()->findOrFail($opened['cash_session']['cash_session_id']);
    }

    private function adjust(string $amount, string $key): void
    {
        $account = $this->account();
        app(PostReceivableAdjustment::class)->handle($this->actor, $key, ['site_id' => $this->site->id,
            'account_id' => $account->id, 'version' => $account->version, 'expected_shift_id' => $this->shift,
            'code' => strtoupper($key), 'signed_amount' => $amount, 'reason' => 'Điều chỉnh nguồn kiểm chứng hồ sơ', 'source_reference' => 'Biên bản hồ sơ ST019']);
    }

    /** @param list<string> $permissions @param list<Site> $sites */
    private function viewer(array $permissions, array $sites = []): User
    {
        $role = Role::factory()->create();
        $ids = Permission::query()->whereIn('code', $permissions)->pluck('id');
        $this->assertCount(count($permissions), $ids);
        $role->permissions()->sync($ids);
        $user = User::factory()->create();
        $user->roles()->attach($role);
        foreach ($sites as $site) {
            $user->sites()->attach($site);
        }

        return $user;
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function body(array $changes = []): array
    {
        return [...['code' => 'KH-ST019', 'name' => 'Khách hàng ST019', 'phone' => '0901234567', 'address' => 'Địa chỉ KH',
            'notes' => 'Ghi chú KH', 'type' => 'WHOLESALE', 'is_active' => true, 'confirm_duplicate_phone' => false], ...$changes];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function intent(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return ['schema' => 1, 'mode' => $mode, 'target_id' => $id, 'body' => $this->body($changes)];
    }

    /** @param array<string,mixed> $changes @return array<string,mixed> */
    private function prepare(array $changes = [], string $mode = 'create', ?string $id = null): array
    {
        return $this->postJson('/crm/customers/save-intent', $this->intent($changes, $mode, $id))->assertOk()->json();
    }

    /** @param array<string,mixed> $prepared */
    private function write(array $prepared, string $key): TestResponse
    {
        return $prepared['mode'] === 'create'
            ? $this->postJson('/api/office/v1/customers', $prepared['body'], ['Idempotency-Key' => $key])
            : $this->putJson('/api/office/v1/customers/'.$prepared['target_id'], $prepared['body'], ['Idempotency-Key' => $key]);
    }

    /** @param array<string,mixed> $prepared @param array<string,mixed> $extra */
    private function recoveryUrl(array $prepared, string $key, array $extra = []): string
    {
        $query = ['request_key' => $key, 'mode' => $prepared['mode'], 'expected_input_hash' => $prepared['input_hash'],
            'confirm_duplicate_phone' => $prepared['body']['confirm_duplicate_phone'] ? '1' : '0', ...($prepared['mode'] === 'update' ? ['target_id' => $prepared['target_id'], 'expected_version' => $prepared['body']['version']] : []), ...$extra];

        return '/crm/customers/save-result?'.http_build_query($query);
    }

    /** @param array<string,mixed> $prepared */
    private function recover(array $prepared, string $key): TestResponse
    {
        return $this->getJson($this->recoveryUrl($prepared, $key));
    }

    /** @param array<string,mixed> $filters */
    private function dataUrl(array $filters = []): string
    {
        return '/crm/customers/profile-data?'.http_build_query($filters);
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function data(array $filters = []): array
    {
        return $this->getJson($this->dataUrl($filters))->assertOk()->json();
    }

    /** @param array<string,mixed> $changes */
    private function catalogCustomer(array $changes = []): Customer
    {
        $number = ++$this->sequence;
        $saved = app(SaveCatalogEntry::class)->handle($this->manager, CatalogKind::Customers,
            $this->body(['code' => 'FIX-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), ...$changes]), 'st019-fixture-'.$number);

        return Customer::query()->findOrFail($saved['document_id']);
    }

    /** @param array<string,mixed> $changes */
    private function nativeEdit(Customer $customer, array $changes, string $key): void
    {
        $current = $customer->fresh();
        $body = $current->only(['code', 'name', 'phone', 'address', 'type', 'notes', 'is_active', 'version']);
        app(SaveCatalogEntry::class)->handle($this->manager, CatalogKind::Customers, [...$body, ...$changes], $key, $customer->id);
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->sole();
    }

    /** @param array<string,mixed> $body */
    private function nativeHash(?string $id, array $body): string
    {
        $fields = array_diff_key($body, ['version' => true, 'confirm_duplicate_phone' => true]);

        return app(CanonicalPayload::class)->hash(['site_id' => null, 'payload' => ['id' => $id, 'fields' => $fields,
            'version' => $body['version'] ?? null, 'confirm_duplicate_phone' => $body['confirm_duplicate_phone'] ?? false]]);
    }

    /** @param array<string,mixed> $entry @param array<string,mixed> $body */
    private function assertEntry(array $entry, array $body, int $version): void
    {
        $this->assertCount(11, $entry);
        foreach (array_diff_key($body, ['version' => true, 'confirm_duplicate_phone' => true]) as $field => $value) {
            $this->assertSame($value, $entry[$field]);
        }
        $this->assertSame($version, $entry['version']);
        $this->assertTrue(Str::isUuid($entry['id']));
        foreach (['created_at', 'updated_at'] as $field) {
            $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z\z/D', $entry[$field]);
        }
        foreach (['debt', 'payments', 'payable', 'stock_qty', 'password'] as $field) {
            $this->assertArrayNotHasKey($field, $entry);
        }
    }
}

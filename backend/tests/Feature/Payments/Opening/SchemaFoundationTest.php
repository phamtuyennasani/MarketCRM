<?php

namespace Tests\Feature\Payments\Opening;

use App\Models\CashEvent;
use App\Models\Customer;
use App\Models\ReceivableEntry;
use App\Models\Shift;
use App\Models\Site;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class SchemaFoundationTest extends TestCase
{
    use SchemaFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schemaFixture();
    }

    public function test_defaults_are_preparing_disabled_and_unknown_including_zero(): void
    {
        $batch = $this->row('receivable_cutover_batches', ['site_id' => $this->site->id, 'code' => 'PREPARING', 'source_note' => 'Draft old book', 'created_by' => $this->actor->id]);
        DB::table('site_payment_settings')->insert(['site_id' => $this->site->id]);
        $account = $this->account();
        $this->assertSame('PREPARING', DB::table('receivable_cutover_batches')->where('id', $batch)->value('state'));
        $this->assertSame(0, (int) DB::table('site_payment_settings')->where('site_id', $this->site->id)->value('enabled'));
        $this->assertSame('NOT_INITIALIZED', DB::table('customer_site_accounts')->where('id', $account)->value('initialization_status'));
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $account)->update(['balance' => '1']), 3819);
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $account)->update(['initialization_status' => 'READY']), 3819);
        $this->reject(fn () => DB::table('site_payment_settings')->where('site_id', $this->site->id)->update(['enabled' => true]), 3819);
        $this->reject(fn () => $this->account(), 1062);
        $this->assertSame(0, DB::table('receivable_entries')->count());
        $this->assertSame(0, DB::table('cash_events')->count());
    }

    public function test_cutover_freeze_requires_complete_scope_and_activation_epoch_cannot_be_fabricated(): void
    {
        $batch = $this->batch();
        $other = $this->batch();
        $otherSnapshot = DB::table('receivable_cutover_batches')->where('id', $other)->value('legacy_close_snapshot_id');
        $this->reject(fn () => DB::table('receivable_cutover_batches')->where('id', $batch)->update(['legacy_close_snapshot_id' => $otherSnapshot]), 1452);
        $this->reject(fn () => DB::table('receivable_cutover_batches')->where('id', $batch)->update(['legacy_shift_id' => null]), 3819);
        $this->reject(fn () => DB::table('receivable_cutover_batches')->where('id', $batch)->update(['state' => 'ACTIVE']), 3819);
        $this->reject(fn () => DB::table('site_payment_settings')->insert(['site_id' => $this->site->id, 'enabled' => true, 'cutover_batch_id' => $batch,
            'activation_epoch_id' => (string) Str::uuid(), 'activated_by' => $this->actor->id, 'activated_at' => $this->stamp]), 1452);
    }

    public function test_opening_zero_has_one_document_entry_and_ready_and_cannot_reopen_under_another_batch(): void
    {
        $account = $this->account();
        $batch = $this->batch();
        $result = $this->opening($account, $batch, '0', true);
        $this->assertSame('0', DB::table('customer_site_accounts')->where('id', $account)->value('balance'));
        $this->assertSame(1, (int) DB::table('customer_site_accounts')->where('id', $account)->value('last_sequence'));
        $this->assertSame('POSTED', DB::table('opening_receivables')->where('id', $result['document'])->value('status'));
        $this->assertSame('0', DB::table('receivable_entries')->where('id', $result['entry'])->value('signed_amount'));
        $this->reject(fn () => $this->opening($account, $this->batch()), 1062);
        $this->assertSame(1, DB::table('opening_receivables')->count());
        $this->assertSame(0, DB::table('cash_events')->count());
    }

    public function test_native_zero_requires_matching_active_epoch_native_origin_and_customer_scope(): void
    {
        $batch = $this->batch(true);
        $epoch = DB::table('receivable_cutover_batches')->where('id', $batch)->value('activation_epoch_id');
        $command = $this->row('request_results', ['operation' => 'catalog.customers.save', 'request_key' => (string) Str::uuid(), 'actor_user_id' => $this->actor->id,
            'site_id' => $this->site->id, 'payload_hash' => hash('sha256', 'native-create')]);
        $proof = $this->row('customer_financial_provenance', ['customer_id' => $this->customer->id, 'site_id' => $this->site->id, 'origin' => 'NATIVE_NEW',
            'observed_financial_state' => 'ACTIVE', 'cutover_batch_id' => $batch, 'activation_epoch_id' => $epoch, 'creation_command_id' => $command,
            'created_by' => $this->actor->id, 'observed_at' => $this->stamp, 'legacy_history_fingerprint' => hash('sha256', 'empty-legacy-history'), 'source_note' => 'Native create under active epoch']);
        $account = $this->account();
        $ready = ['initialization_status' => 'READY', 'initialization_origin' => 'NEW_CUSTOMER_ZERO', 'initialized_by' => $this->actor->id,
            'initialized_at' => $this->stamp, 'cutover_batch_id' => $batch, 'native_provenance_id' => $proof,
            'native_activation_epoch_id' => $epoch, 'native_provenance_origin' => 'NATIVE_NEW'];
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $account)->update([...$ready, 'native_activation_epoch_id' => (string) Str::uuid()]), 1452);
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $account)->update([...$ready, 'native_activation_epoch_id' => null]), 3819);
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $account)->update([...$ready, 'initialization_origin' => null]), 3819);
        $otherAccount = $this->account(Customer::factory()->create());
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $otherAccount)->update($ready), 1452);
        DB::table('customer_site_accounts')->where('id', $account)->update($ready);
        $this->assertSame('0', DB::table('customer_site_accounts')->where('id', $account)->value('balance'));
        $this->assertSame(0, DB::table('receivable_entries')->count());
    }

    public function test_entry_source_identity_customer_scope_arithmetic_sequence_and_leg_are_physical_guards(): void
    {
        $account = $this->account();
        $result = $this->opening($account, $this->batch(), '1000000', true);
        $row = (array) DB::table('receivable_entries')->where('id', $result['entry'])->first();
        $this->reject(fn () => DB::table('receivable_entries')->where('id', $row['id'])->update(['customer_id' => Customer::factory()->create()->id]), 1452);
        $this->reject(fn () => DB::table('receivable_entries')->where('id', $row['id'])->update(['source_id' => (string) Str::uuid()]), 3819);
        $this->reject(fn () => DB::table('receivable_entries')->where('id', $row['id'])->update(['source_leg' => 'FAKE_LEG']), 3819);
        $this->reject(fn () => DB::table('receivable_entries')->where('id', $row['id'])->update(['balance_after' => '999999']), 3819);
        $this->reject(fn () => DB::table('receivable_entries')->insert([...$row, 'id' => (string) Str::uuid(), 'sequence' => 2]), 1062);
        $this->assertSame('1000000', DB::table('customer_site_accounts')->where('id', $account)->value('balance'));
    }

    public function test_native_ready_cannot_use_preparing_or_import_proof_as_an_active_new_customer(): void
    {
        $preparing = $this->row('receivable_cutover_batches', ['site_id' => $this->site->id, 'code' => 'PROPOSED', 'source_note' => 'Still trading stock only', 'created_by' => $this->actor->id]);
        $command = $this->row('request_results', ['operation' => 'catalog.customers.save', 'request_key' => (string) Str::uuid(), 'actor_user_id' => $this->actor->id,
            'site_id' => $this->site->id, 'payload_hash' => hash('sha256', 'preparing-native-create')]);
        $proof = $this->row('customer_financial_provenance', ['customer_id' => $this->customer->id, 'site_id' => $this->site->id, 'origin' => 'NATIVE_NEW',
            'observed_financial_state' => 'PREPARING', 'cutover_batch_id' => $preparing, 'creation_command_id' => $command,
            'created_by' => $this->actor->id, 'observed_at' => $this->stamp, 'legacy_history_fingerprint' => hash('sha256', 'legacy'), 'source_note' => 'Created after proposed timestamp but not active']);
        $account = $this->account();
        $ready = ['initialization_status' => 'READY', 'initialization_origin' => 'NEW_CUSTOMER_ZERO', 'initialized_by' => $this->actor->id,
            'initialized_at' => $this->stamp, 'cutover_batch_id' => $preparing, 'native_provenance_id' => $proof,
            'native_activation_epoch_id' => (string) Str::uuid(), 'native_provenance_origin' => 'NATIVE_NEW'];
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $account)->update($ready), 1452);
        $importCustomer = Customer::factory()->create();
        $active = $this->batch(true);
        $epoch = DB::table('receivable_cutover_batches')->where('id', $active)->value('activation_epoch_id');
        $importProof = $this->row('customer_financial_provenance', ['customer_id' => $importCustomer->id, 'site_id' => $this->site->id, 'origin' => 'LEGACY_IMPORT',
            'observed_financial_state' => 'ACTIVE', 'cutover_batch_id' => $active, 'activation_epoch_id' => $epoch,
            'created_by' => $this->actor->id, 'observed_at' => $this->stamp, 'legacy_history_fingerprint' => hash('sha256', 'imported-legacy'), 'source_note' => 'Late import still needs explicit opening']);
        $importAccount = $this->account($importCustomer);
        $this->reject(fn () => DB::table('customer_site_accounts')->where('id', $importAccount)->update([
            ...$ready, 'cutover_batch_id' => $active, 'native_provenance_id' => $importProof, 'native_activation_epoch_id' => $epoch,
        ]), 1452);
        $this->assertSame(0, DB::table('customer_site_accounts')->where('initialization_status', 'READY')->count());
        $this->assertSame(0, DB::table('receivable_entries')->count());
    }

    public function test_cash_mode_is_real_composite_fk_and_null_scope_cannot_bypass_it(): void
    {
        $stock = Shift::factory()->create(['site_id' => $this->site->id]);
        $this->reject(fn () => $this->schemaCashSession('0', $stock), 1452);
        $this->reject(fn () => $this->row('cash_sessions', ['site_id' => $stock->site_id, 'shift_id' => $stock->id, 'business_period_id' => $stock->business_period_id,
            'expected_operating_mode' => 'STOCK_ONLY', 'responsible_user_id' => $this->actor->id, 'opening_amount' => '0', 'opened_by' => $this->actor->id, 'opened_at' => $this->stamp]), 3819);
        $this->reject(fn () => $this->row('cash_sessions', ['site_id' => $stock->site_id, 'shift_id' => null, 'business_period_id' => $stock->business_period_id,
            'responsible_user_id' => $this->actor->id, 'opening_amount' => '0', 'opened_by' => $this->actor->id, 'opened_at' => $this->stamp]), 1048);
    }

    public function test_immediate_foreign_keys_allow_many_source_opening_without_double_count_and_reject_reuse(): void
    {
        $session = $this->schemaCashSession('30');
        $a = $this->source('10');
        $b = $this->source('20');
        $uses = [$this->useSource($session, $a, '10'), $this->useSource($session, $b, '20')];
        $event = $this->event($session, '30');
        DB::table('cash_source_uses')->whereIn('id', $uses)->update(['cash_event_id' => $event, 'status' => 'POSTED']);
        DB::table('cash_sessions')->where('id', $session['id'])->update(['state' => 'OPEN', 'opening_event_id' => $event, 'posted_balance' => '30', 'last_sequence' => 1]);
        $this->assertSame('30', DB::table('cash_events')->where('cash_session_id', $session['id'])->sum('signed_amount'));
        $this->assertSame(1, DB::table('cash_events')->count());
        $this->assertSame(2, DB::table('cash_source_uses')->where('cash_event_id', $event)->count());
        $this->reject(fn () => $this->useSource($session, $a, '10', 'FUNDING'), 1062);
        $this->reject(fn () => DB::table('cash_source_uses')->where('id', $uses[0])->update(['purpose' => 'FUNDING']), 1452);
        $other = Site::factory()->create();
        $this->reject(fn () => DB::table('cash_source_uses')->where('id', $uses[0])->update(['site_id' => $other->id]), 1452);
    }

    public function test_zero_opening_has_real_source_use_event_and_zero_funding_is_not_permitted(): void
    {
        $session = $this->schemaCashSession();
        $source = $this->source('0', $session['shift']);
        $use = $this->useSource($session, $source, '0');
        $event = $this->event($session, '0');
        DB::table('cash_source_uses')->where('id', $use)->update(['cash_event_id' => $event, 'status' => 'POSTED']);
        DB::table('cash_sessions')->where('id', $session['id'])->update(['state' => 'OPEN', 'opening_event_id' => $event, 'last_sequence' => 1]);
        $this->assertSame('0', DB::table('cash_sessions')->where('id', $session['id'])->value('posted_balance'));
        $this->assertSame(1, DB::table('cash_events')->count());
        $unusedZero = $this->source('0', $session['shift']);
        $this->reject(fn () => $this->useSource($session, $unusedZero, '0', 'FUNDING'), 3819);
        $this->reject(fn () => $this->source('0'), 3819);
        $this->reject(fn () => DB::table('cash_sessions')->where('id', $session['id'])->update(['opening_event_id' => null]), 3819);
    }

    public function test_funding_event_links_only_its_typed_use_and_cannot_replace_the_opening_reference(): void
    {
        $session = $this->schemaCashSession('10');
        $openingUse = $this->useSource($session, $this->source('10'), '10');
        $openingEvent = $this->event($session, '10');
        DB::table('cash_source_uses')->where('id', $openingUse)->update(['status' => 'POSTED', 'cash_event_id' => $openingEvent]);
        DB::table('cash_sessions')->where('id', $session['id'])->update(['state' => 'OPEN', 'opening_event_id' => $openingEvent, 'posted_balance' => '10', 'last_sequence' => 1]);
        $fundingUse = $this->useSource($session, $this->source('20'), '20', 'FUNDING');
        $fundingEvent = $this->event($session, '20', $fundingUse, 2);
        DB::table('cash_source_uses')->where('id', $fundingUse)->update(['status' => 'POSTED', 'cash_event_id' => $fundingEvent]);
        $this->reject(fn () => DB::table('cash_sessions')->where('id', $session['id'])->update(['opening_event_id' => $fundingEvent]), 1452);
        $this->reject(fn () => DB::table('cash_events')->where('id', $fundingEvent)->update(['source_id' => $openingUse]), 3819);
        $this->assertSame('30', DB::table('cash_events')->where('cash_session_id', $session['id'])->sum('signed_amount'));
    }

    public function test_models_reject_direct_mutation_of_ledger_and_deleting_zero_history(): void
    {
        $result = $this->opening($this->account(), $this->batch(), '0', true);
        try {
            ReceivableEntry::query()->findOrFail($result['entry'])->update(['signed_amount' => '1']);
            $this->fail('Ledger is immutable at the model boundary.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_HISTORY_IMMUTABLE', $error->errorCode);
        }
        $session = $this->schemaCashSession();
        $event = $this->event($session, '0');
        try {
            CashEvent::query()->findOrFail($event)->delete();
            $this->fail('Zero-value ledger history cannot be deleted.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_HISTORY_IMMUTABLE', $error->errorCode);
        }
    }

    public function test_down_refuses_even_unknown_zero_account_before_any_ddl(): void
    {
        $account = $this->account();
        $before = DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false);
        $shiftDdl = (array) DB::selectOne('SHOW CREATE TABLE shifts');
        $migration = require database_path('migrations/payments/2026_12_03_000000_create_payments_foundation_tables.php');
        try {
            $migration->down();
            $this->fail('Down cannot erase foundation data, even0.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Refuse downgrade', $error->getMessage());
        }
        $this->assertSame($before, DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false));
        $this->assertSame($shiftDdl, (array) DB::selectOne('SHOW CREATE TABLE shifts'));
        $this->assertTrue(Schema::hasTable('cash_events'));
        $this->assertSame(1, DB::table('customer_site_accounts')->where('id', $account)->count());
    }
}

<?php

namespace Tests\Feature\Payments\Opening;

use App\Models\AuditLog;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\Permission;
use App\Models\ReceivableAdjustment;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Modules\Payments\PaymentInformationService;
use App\Modules\Receivables\Actions\PostEntry;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Actions\PostReceivableAdjustment;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class OpeningReceivablesTest extends OpeningTestCase
{
    public static function amounts(): array
    {
        return ['positive' => ['1000000'], 'explicit zero' => ['0']];
    }

    #[DataProvider('amounts')]
    public function test_cn19_cn28_legacy_opening_including_zero_is_exactly_one_document_entry_and_ready_account(string $amount): void
    {
        $this->frozen();
        if ($amount === '0') {
            $this->customer->update(['is_active' => false]);
        }
        $before = $this->businessCounts();
        $input = $this->openingInput($amount);
        $result = app(PostOpeningReceivable::class)->handle($this->actor, 'opening-one', $input);
        $this->assertSame('READY', $result['initialization_status']);
        $this->assertSame($amount, $result['balance']);
        $this->assertSame('1', $result['last_sequence']);
        $this->assertSame(2, $result['version']);
        $account = CustomerSiteAccount::query()->sole();
        $entry = ReceivableEntry::query()->sole();
        $this->assertSame('LEGACY_OPENING', $account->initialization_origin);
        $this->assertSame($result['document_id'], $account->opening_receivable_id);
        $this->assertSame($result['document_id'], $entry->opening_receivable_id);
        $this->assertSame('OPENING', $entry->source_leg);
        $this->assertSame('0', $entry->balance_before);
        $this->assertSame($amount, $entry->balance_after);
        $this->assertNull($entry->shift_id);
        $this->assertNull($entry->business_period_id);
        $this->assertSame('POSTED', OpeningReceivable::query()->sole()->status);
        $this->assertSame($before, $this->businessCounts());
        $this->assertCommandResultSame($result, app(PostOpeningReceivable::class)->handle($this->actor, 'opening-one', $input));
        $this->assertSame(1, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
        $this->artisan('crm:reconcile-receivables')->assertSuccessful();
    }

    public function test_missing_account_and_explicit_not_initialized_are_unknown_until_verified(): void
    {
        $info = app(PaymentInformationService::class)->account($this->actor, $this->customer->id, $this->site->id);
        $this->assertNull($info['balance']);
        $this->assertSame(0, $info['version']);
        $this->assertSame(0, CustomerSiteAccount::count());
        $account = CustomerSiteAccount::query()->create(['customer_id' => $this->customer->id, 'site_id' => $this->site->id,
            'balance' => '0', 'last_sequence' => '0', 'version' => 1, 'initialization_status' => 'NOT_INITIALIZED']);
        $this->assertNull(app(PaymentInformationService::class)->account($this->actor, $this->customer->id, $this->site->id)['balance']);
        $this->assertSame('0', $account->balance);
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_cn29_new_key_even_new_code_cannot_initialize_again_after_zero(): void
    {
        $this->frozen();
        $this->opening('0');
        $input = [...$this->openingInput('20'), 'code' => 'OPENING-TWO'];
        $this->domain('RECEIVABLE_ALREADY_INITIALIZED', fn () => app(PostOpeningReceivable::class)->handle($this->actor, 'opening-two', $input));
        $this->assertSame(1, OpeningReceivable::count());
        $this->assertSame(1, ReceivableEntry::count());
        $this->assertSame(1, RequestResult::query()->where('operation', PostOpeningReceivable::OPERATION)->count());
    }

    public function test_opening_rejects_unfrozen_state_and_stale_final_basis_without_materializing_account(): void
    {
        $this->frozen();
        $input = $this->openingInput();
        $this->domain('RECEIVABLE_LEGACY_BASIS_CHANGED', fn () => app(PostOpeningReceivable::class)->handle($this->actor, 'opening-stale', [...$input, 'legacy_basis_fingerprint' => str_repeat('f', 64)]));
        DB::table('receivable_cutover_batches')->where('id', $this->batch->id)->update(['legacy_basis_fingerprint' => str_repeat('a', 64)]);
        $this->domain('RECEIVABLE_LEGACY_BASIS_CHANGED', fn () => app(PostOpeningReceivable::class)->handle($this->actor, 'opening-forged-basis', [...$input, 'legacy_basis_fingerprint' => str_repeat('a', 64)]));
        DB::table('site_payment_settings')->where('site_id', $this->site->id)->update(['cutover_batch_id' => null]);
        $this->domain('RECEIVABLE_CUTOVER_NOT_FROZEN', fn () => app(PostOpeningReceivable::class)->handle($this->actor, 'opening-unselected', $input));
        $this->assertSame(0, CustomerSiteAccount::count());
        $this->assertSame(0, ReceivableEntry::count());
    }

    public function test_legacy_shift_reopened_after_freeze_blocks_opening_and_preserves_ledger(): void
    {
        $this->frozen();
        DB::table('shifts')->where('id', $this->shift)->update(['closed_at' => $this->batch->final_cutoff_at->addMicrosecond()->format('Y-m-d H:i:s.u')]);
        $this->domain('RECEIVABLE_LEGACY_BASIS_CHANGED', fn () => $this->opening());
        // Corruption fixture models an incompatible old writer, never an allowed transition.
        DB::table('shifts')->where('id', $this->shift)->update(['status' => 'OPEN', 'closed_at' => null, 'closed_by' => null]);
        $this->domain('RECEIVABLE_LEGACY_BASIS_CHANGED', fn () => $this->opening());
        $this->assertSame(0, OpeningReceivable::count());
        $this->assertSame(0, CustomerSiteAccount::count());
    }

    public function test_replay_requires_current_read_scope_but_not_current_write_permission_or_legacy_shift_state(): void
    {
        $this->frozen();
        $input = $this->openingInput();
        $result = app(PostOpeningReceivable::class)->handle($this->actor, 'opening-replay', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'receivables.initialize')->value('id'));
        $this->assertCommandResultSame($result, app(PostOpeningReceivable::class)->handle($this->actor, 'opening-replay', $input));
        $this->actor->sites()->detach($this->site->id);
        $this->expectException(AuthorizationException::class);
        app(PostOpeningReceivable::class)->handle($this->actor, 'opening-replay', $input);
    }

    public function test_cross_site_write_is_denied_without_account_or_request_history(): void
    {
        $this->frozen();
        $this->actor->sites()->detach($this->site->id);
        try {
            $this->opening();
            $this->fail('Expected current site denial.');
        } catch (AuthorizationException) {
            $this->assertSame(0, OpeningReceivable::count());
            $this->assertSame(0, CustomerSiteAccount::count());
            $this->assertSame(0, RequestResult::query()->where('operation', PostOpeningReceivable::OPERATION)->count());
        }
    }

    public function test_fault_after_entry_projection_and_audit_rolls_back_then_same_key_posts_once(): void
    {
        $this->frozen();
        $input = $this->openingInput();
        $fault = true;
        AuditLog::creating(function (AuditLog $audit) use (&$fault): void {
            if ($fault && $audit->action === 'receivables.opening.posted') {
                throw new RuntimeException('Injected opening audit fault');
            }
        });
        try {
            app(PostOpeningReceivable::class)->handle($this->actor, 'opening-fault', $input);
            $this->fail('Expected injected fault');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected opening audit fault', $error->getMessage());
            $this->assertSame(0, ReceivableEntry::count());
            $this->assertSame(0, OpeningReceivable::count());
            $this->assertSame(0, CustomerSiteAccount::count());
            $this->assertSame(0, RequestResult::query()->where('operation', PostOpeningReceivable::OPERATION)->count());
        } finally {
            $fault = false;
        }
        $result = app(PostOpeningReceivable::class)->handle($this->actor, 'opening-fault', $input);
        $this->assertSame('1000000', $result['balance']);
        $this->assertSame(1, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_adjustments_are_signed_persisted_sources_cap_reductions_and_do_not_move_cash(): void
    {
        $this->active();
        $opening = $this->opening('100');
        $shift = $this->cashShift();
        $input = ['account_id' => $opening['account_id'], 'site_id' => $this->site->id, 'version' => $opening['version'],
            'expected_shift_id' => $shift->id, 'code' => 'ADJUST-ONE', 'signed_amount' => '-40', 'reason' => 'Xác nhận sai số sổ cũ', 'source_reference' => 'Biên bản được quản lý phê duyệt'];
        $cash = DB::table('cash_events')->count();
        $result = app(PostReceivableAdjustment::class)->handle($this->actor, 'adjust-one', $input);
        $this->assertSame('60', $result['balance']);
        $this->assertSame('2', $result['last_sequence']);
        $this->assertSame($cash, DB::table('cash_events')->count());
        $this->domain('RECEIVABLE_AMOUNT_INVALID', fn () => app(PostReceivableAdjustment::class)->handle($this->actor, 'adjust-excess', [...$input, 'code' => 'ADJUST-TWO', 'version' => $result['version'], 'signed_amount' => '-61']));
        $this->assertSame(2, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
        DB::table('shifts')->where('id', $shift->id)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => $shift->opened_at->format('Y-m-d H:i:s.u')]);
        $this->assertCommandResultSame($result, app(PostReceivableAdjustment::class)->handle($this->actor, 'adjust-one', $input));
    }

    public function test_direct_writer_requires_transaction_and_rejects_posted_or_unregistered_source(): void
    {
        $this->active();
        $result = $this->opening('0');
        try {
            app(PostEntry::class)->post($this->actor, 'OPENING_RECEIVABLE', $result['document_id']);
            $this->fail('Expected outer transaction guard');
        } catch (\LogicException) {
            $this->assertSame(1, ReceivableEntry::count());
        }
        $this->domain('RECEIVABLE_SOURCE_INVALID', fn () => DB::transaction(fn () => app(PostEntry::class)->post($this->actor, 'OPENING_RECEIVABLE', $result['document_id'])));
        $this->domain('RECEIVABLE_SOURCE_UNSUPPORTED', fn () => DB::transaction(fn () => app(PostEntry::class)->post($this->actor, 'SALE_CREDIT', $result['document_id'])));
        $shift = $this->cashShift();
        $this->domain('RECEIVABLE_SOURCE_INVALID', fn () => DB::transaction(function () use ($result, $shift) {
            $forged = ReceivableAdjustment::query()->create(['code' => 'FORGED-INTERNAL', 'account_id' => $result['account_id'],
                'customer_id' => $this->customer->id, 'site_id' => $this->site->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
                'signed_amount' => '1', 'reason' => 'Không có command claim', 'source_reference' => 'Direct arbitrary source attempt',
                'approver_id' => $this->actor->id, 'approved_at' => app(Clock::class)->now(), 'posted_by' => $this->actor->id,
                'posted_at' => app(Clock::class)->now(), 'status' => 'POSTING']);

            return app(PostEntry::class)->post($this->actor, 'RECEIVABLE_ADJUSTMENT', $forged->id);
        }));
        $this->assertSame(1, ReceivableEntry::count());
        $this->assertSame(0, ReceivableAdjustment::count());
    }

    public function test_reconcile_detects_source_amount_mismatch_even_when_account_sum_still_matches(): void
    {
        $this->frozen();
        $result = $this->opening('100');
        $before = CustomerSiteAccount::query()->sole()->getRawOriginal();
        DB::table('opening_receivables')->where('id', $result['document_id'])->update(['opening_amount' => '101']);
        $issues = app(ReconcileReceivablesQuery::class)->read();
        $this->assertContains('SOURCE_ENTRY_LEGS', array_column($issues, 'reason'));
        $this->assertSame($before, CustomerSiteAccount::query()->sole()->getRawOriginal());
        $this->artisan('crm:reconcile-receivables')->assertFailed();
    }

    public function test_reconcile_detects_both_a_missing_semantic_leg_and_an_entry_whose_source_was_removed(): void
    {
        $this->frozen();
        $result = $this->opening('100');
        $source = OpeningReceivable::query()->sole()->getRawOriginal();
        // Isolated corruption fixture: preserve the ledger to exercise entry -> source.
        // FOREIGN_KEY_CHECKS is restored even if the corruption setup fails.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::table('opening_receivables')->where('id', $result['document_id'])->delete();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        $issues = app(ReconcileReceivablesQuery::class)->read();
        $this->assertContains('ENTRY_SOURCE_MISSING_OR_UNSUPPORTED', array_column($issues, 'reason'));
        $this->assertSame(1, ReceivableEntry::count());
        DB::table('opening_receivables')->insert($source);
        DB::table('receivable_entries')->delete();
        $issues = app(ReconcileReceivablesQuery::class)->read();
        $this->assertContains('SOURCE_ENTRY_LEGS', array_column($issues, 'reason'));
        $this->assertContains('ACCOUNT_PROJECTION', array_column($issues, 'reason'));
    }

    public static function invalidAmounts(): array
    {
        return [[0], [1.0], ['1.2'], ['1e3'], ['-1'], ['100000000000000000000']];
    }

    #[DataProvider('invalidAmounts')]
    public function test_opening_requires_exact_nonnegative_money_strings(mixed $amount): void
    {
        $this->frozen();
        $input = [...$this->openingInput(), 'opening_amount' => $amount];
        $this->expectException(ValidationException::class);
        app(PostOpeningReceivable::class)->handle($this->actor, 'opening-invalid', $input);
    }

    private function businessCounts(): array
    {
        return collect(['sales', 'sale_items', 'stock_events', 'stock_movements', 'cash_events', 'cash_source_uses'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }
}

<?php

namespace Tests\Feature\Payments\Cash;

use App\Models\CashEvent;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Actions\PostCashEvent;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Identity\Access;
use App\Support\Commands\RequestResultLookup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Support\CashOpeningCommand;

class CommandsTest extends CashTestCase
{
    use AuthenticatesApiDevice;

    public function test_explicit_zero_opening_records_a_tied_count_source_use_and_one_zero_event_without_stock_or_debt(): void
    {
        $this->active();
        $before = $this->cashCounts();
        $session = $this->openCash();
        $source = CashSource::query()->sole();
        $use = CashSourceUse::query()->sole();
        $event = CashEvent::query()->sole();
        $this->assertSame('OPEN', $session->state);
        $this->assertSame('0', $session->opening_amount);
        $this->assertSame('0', $session->posted_balance);
        $this->assertSame('1', $session->last_sequence);
        $this->assertSame('ZERO_OPENING_COUNT', $source->source_kind);
        $this->assertNull($source->giver_id);
        $this->assertSame($session->shift_id, $source->intended_shift_id);
        $this->assertSame($session->business_period_id, $source->intended_business_period_id);
        $this->assertSame($this->actor->id, $source->confirmed_by);
        $this->assertSame($source->id, $use->cash_source_id);
        $this->assertSame('POSTED', $use->status);
        $this->assertSame($event->id, $use->cash_event_id);
        $this->assertSame($event->id, $session->opening_event_id);
        $this->assertSame('CASH_SESSION', $event->source_type);
        $this->assertSame($session->id, $event->source_id);
        $this->assertSame('0', $event->signed_amount);
        $this->assertSame($before['stock_events'], DB::table('stock_events')->count());
        $this->assertSame($before['receivable_entries'], DB::table('receivable_entries')->count());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }

    public function test_many_opening_sources_create_one_aggregate_event_and_header_is_not_added_twice(): void
    {
        $this->active();
        $first = $this->confirmedSource('100000', 'opening-source-one');
        $second = $this->confirmedSource('250000', 'opening-source-two');
        $session = $this->openCash('350000', [$second->id, $first->id]);
        $this->assertSame(2, CashSourceUse::count());
        $this->assertSame(1, CashEvent::count());
        $this->assertSame('350000', $session->opening_amount);
        $this->assertSame('350000', $session->posted_balance);
        $this->assertSame('350000', CashEvent::query()->sole()->signed_amount);
        $this->assertSame([$session->opening_event_id], CashSourceUse::query()->distinct()->pluck('cash_event_id')->all());
        $this->domain('CASH_SOURCE_USED', fn () => app(FundCashSession::class)->handle($this->actor, 'reuse-opening-source', $this->fundInput($session, $first)));
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }

    public function test_opening_requires_an_explicit_count_and_exact_complete_confirmed_sources(): void
    {
        $this->active();
        $source = $this->confirmedSource('100000');
        $before = $this->cashCounts();
        $this->domain('CASH_OPENING_AMOUNT_MISMATCH', fn () => $this->openCash('99999', [$source->id]));
        $this->assertSame($before, $this->cashCounts());
        try {
            app(CashOpeningCommand::class)->handle($this->actor, 'forgot-opening-count', $this->site->id, $this->batch->effective_business_period_id, ['cash_source_ids' => []]);
            $this->fail('Missing opening amount must never mean a zero count.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('opening_amount', $error->errors());
        }
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_funding_has_one_event_one_use_and_replay_ignores_new_operational_state_but_checks_current_acl(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource('120000');
        $input = $this->fundInput($session, $source);
        $first = app(FundCashSession::class)->handle($this->actor, 'fund-one', $input);
        $this->assertSame('120000', $first['posted_balance']);
        $this->assertSame('2', $first['last_sequence']);
        $this->assertSame(2, $first['version']);
        $event = CashEvent::query()->where('event_type', 'FUNDING')->sole();
        $this->assertSame($first['cash_source_use_id'], $event->cash_source_use_id);
        $this->assertSame($event->cash_source_use_id, $event->source_id);
        DB::transaction(function () use ($session): void {
            Shift::query()->whereKey($session->shift_id)->update(['status' => 'COUNTING']);
            $session->refresh()->fill(['state' => 'COUNTING'])->save();
        });
        $counts = $this->cashCounts();
        $replay = app(FundCashSession::class)->handle($this->actor, 'fund-one', $input);
        unset($replay['replayed']);
        $this->assertEquals($first, $replay);
        $this->assertSame($counts, $this->cashCounts());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
        $permissionIds = Permission::query()->whereIn('code', ['cash.view', 'cash.sessions.fund'])->pluck('id');
        foreach ($this->actor->roles as $role) {
            $role->permissions()->detach($permissionIds);
        }
        try {
            app(FundCashSession::class)->handle($this->actor, 'fund-one', $input);
            $this->fail('Revoked financial rights must block old result replay.');
        } catch (AuthorizationException) {
            $this->assertSame($counts, $this->cashCounts());
        }
    }

    public function test_default_disabled_runtime_and_stale_session_version_cannot_consume_a_source(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource();
        $before = $this->cashCounts();
        config(['payments.enabled' => false]);
        $this->domain('PAYMENTS_NOT_ENABLED', fn () => app(FundCashSession::class)->handle($this->actor, 'disabled-fund', $this->fundInput($session, $source)));
        config(['payments.enabled' => true]);
        $this->domain('CASH_SESSION_VERSION_CONFLICT', fn () => app(FundCashSession::class)->handle($this->actor, 'stale-fund', [...$this->fundInput($session, $source), 'version' => 99]));
        $this->assertSame($before, $this->cashCounts());
        $this->assertSame(0, CashSourceUse::query()->where('cash_source_id', $source->id)->count());
    }

    public function test_manager_source_is_a_positive_actual_receipt_confirmed_by_the_receiver_and_can_remain_unused(): void
    {
        $this->active();
        $source = $this->confirmedSource();
        $this->assertSame('MANAGER_FUNDING_RECEIPT', $source->source_kind);
        $this->assertSame($this->actor->id, $source->confirmed_by);
        $this->assertSame(0, CashEvent::count());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
        $other = User::factory()->create();
        $other->sites()->attach($this->site);
        $input = ['site_id' => $this->site->id, 'code' => 'NO-IMPERSONATION', 'confirmed_amount' => '100',
            'giver_id' => $this->actor->id, 'receiver_id' => $other->id, 'evidence_note' => 'Đã nhận tiền'];
        $before = $this->cashCounts();
        try {
            app(ConfirmCashSource::class)->handle($this->actor, 'confirm-other-receiver', $input);
            $this->fail('The operator cannot pretend that another receiver confirmed receipt.');
        } catch (AuthorizationException) {
            $this->assertSame($before, $this->cashCounts());
        }
        try {
            app(ConfirmCashSource::class)->handle($this->actor, 'confirm-zero-manager', [...$input, 'receiver_id' => $this->actor->id, 'confirmed_amount' => '0']);
            $this->fail('A manager funding receipt must be positive.');
        } catch (ValidationException) {
            $this->assertSame($before, $this->cashCounts());
        }
    }

    public function test_writer_requires_outer_transaction_and_rejects_unregistered_source_or_wrong_amount(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource();
        try {
            app(PostCashEvent::class)->post($this->actor, $session, 'FUNDING', 'CASH_SOURCE_USE', $source->id, '1');
            $this->fail('Internal cash writer cannot own a transaction.');
        } catch (LogicException) {
            $this->assertSame(1, CashEvent::count());
        }
        $this->domain('CASH_SOURCE_UNSUPPORTED', fn () => DB::transaction(fn () => app(PostCashEvent::class)->post($this->actor, $session, 'FUNDING', 'FAKE_SOURCE', $source->id, '1')));
        $before = $this->cashCounts();
        $this->domain('CASH_SOURCE_PROOF_INVALID', function () use ($session, $source): void {
            DB::transaction(function () use ($session, $source): void {
                $use = CashSourceUse::query()->create(['cash_source_id' => $source->id, 'cash_session_id' => $session->id, 'site_id' => $session->site_id,
                    'shift_id' => $session->shift_id, 'business_period_id' => $session->business_period_id, 'purpose' => 'FUNDING', 'amount' => '99999',
                    'status' => 'POSTING', 'actor_id' => $this->actor->id, 'posted_at' => now()]);
                app(PostCashEvent::class)->post($this->actor, $session, 'FUNDING', 'CASH_SOURCE_USE', $use->id, '99999');
            });
        });
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_cash_queries_require_current_point_permission_and_return_exact_strings(): void
    {
        $this->active();
        $source = $this->confirmedSource('99999999999999999999');
        $session = $this->openCash($source->confirmed_amount, [$source->id]);
        $detail = app(CashQuery::class)->session($this->actor, $session->id);
        $this->assertSame('99999999999999999999', $detail['posted_balance']);
        $this->assertSame('1', $detail['events'][0]['sequence']);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if ($query->connectionName === 'mysql_report' && str_contains($query->sql, 'from `cash_source_uses`')) {
                $queries[] = $query->sql;
            }
        });
        $listed = app(CashQuery::class)->sources($this->actor, ['site_id' => $this->site->id, 'per_page' => 1]);
        $this->assertCount(1, $queries, 'Use state must be loaded in one batched snapshot query.');
        $this->assertSame($session->id, $listed['data'][0]['use']['cash_session_id']);
        $this->assertSame(['current_page' => 1, 'per_page' => 1, 'total' => 1, 'last_page' => 1], $listed['meta']);
        $secondPage = app(CashQuery::class)->sources($this->actor, ['site_id' => $this->site->id, 'per_page' => 1, 'page' => 2]);
        $this->assertSame([], $secondPage['data']);
        $this->assertSame(1, $secondPage['meta']['total']);
        $this->assertSame([], app(CashQuery::class)->sources($this->actor, ['site_id' => $this->site->id, 'unused_only' => true])['data']);
        $this->actor->sites()->detach($this->site);
        $this->expectException(AuthorizationException::class);
        app(CashQuery::class)->source($this->actor, $source->id);
    }

    public function test_core_profile_rejects_all_cash_paths_before_any_payment_table_query_or_request_claim(): void
    {
        $this->active();
        $before = $this->cashCounts();
        config(['crm.schema_profile' => 'core']);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->domain('PAYMENTS_MODULE_UNAVAILABLE', fn () => app(ConfirmCashSource::class)->handle($this->actor, 'no-core-source', []));
        $this->domain('PAYMENTS_MODULE_UNAVAILABLE', fn () => app(FundCashSession::class)->handle($this->actor, 'no-core-fund', []));
        $this->domain('PAYMENTS_MODULE_UNAVAILABLE', fn () => app(CashQuery::class)->sources($this->actor, []));
        $this->domain('PAYMENTS_MODULE_UNAVAILABLE', fn () => app(CashReconciliation::class)->reconcile());
        $this->assertSame([], $queries);
        config(['crm.schema_profile' => 'full']);
        $this->assertSame($before, $this->cashCounts());
        $this->assertSame(0, RequestResult::query()->where('request_key', 'like', 'no-core-%')->count());
    }

    public function test_funding_overflow_rolls_back_source_use_event_and_request_without_rounding_a_large_balance(): void
    {
        $this->active();
        $opening = $this->confirmedSource('99999999999999999999', 'max-source');
        $session = $this->openCash($opening->confirmed_amount, [$opening->id]);
        $funding = $this->confirmedSource('1', 'overflow-source');
        $before = $this->cashCounts();
        $this->domain('CASH_AMOUNT_LIMIT', fn () => app(FundCashSession::class)->handle($this->actor, 'overflow-fund', $this->fundInput($session, $funding)));
        $this->assertSame($before, $this->cashCounts());
        $this->assertSame('99999999999999999999', $session->fresh()->posted_balance);
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }

    public function test_confirm_source_replay_is_immutable_and_a_different_key_cannot_reuse_its_stable_code(): void
    {
        $this->active();
        $source = $this->confirmedSource();
        $input = ['site_id' => $source->site_id, 'code' => $source->code, 'confirmed_amount' => $source->confirmed_amount,
            'giver_id' => $source->giver_id, 'receiver_id' => $source->receiver_id, 'evidence_note' => $source->evidence_note];
        $before = $this->cashCounts();
        $result = app(ConfirmCashSource::class)->handle($this->actor, 'cash-source-one', $input);
        $this->assertSame($source->id, $result['document_id']);
        $this->domain('CASH_SOURCE_CODE_EXISTS', fn () => app(ConfirmCashSource::class)->handle($this->actor, 'other-source-same-code', $input));
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_opening_result_replays_after_counting_begins_without_creating_another_zero_source(): void
    {
        $this->active();
        $session = $this->openCash();
        DB::transaction(function () use ($session): void {
            Shift::query()->whereKey($session->shift_id)->update(['status' => 'COUNTING']);
            $session->fill(['state' => 'COUNTING'])->save();
        });
        $before = $this->cashCounts();
        $result = app(CashOpeningCommand::class)->handle($this->actor, 'cash-open-one', $this->site->id,
            $this->batch->effective_business_period_id, ['opening_amount' => '0', 'cash_source_ids' => []]);
        $this->assertSame($session->id, $result['cash_session_id']);
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_zero_count_cannot_reuse_a_completed_old_shift_opening_claim_as_its_creation_proof(): void
    {
        $this->active();
        $oldRequest = RequestResult::query()->where('operation', 'shifts.open')->where('result_reference', $this->shift)->sole();
        $before = $this->cashCounts();
        $reached = false;
        $hook = 'eloquent.creating: '.CashSource::class;
        Event::listen($hook, function (CashSource $source) use ($oldRequest, &$reached): void {
            if ($source->source_kind === 'ZERO_OPENING_COUNT') {
                $reached = true;
                $source->request_result_id = $oldRequest->id;
            }
        });
        try {
            $this->domain('CASH_SOURCE_PROOF_INVALID', fn () => $this->openCash());
        } finally {
            Event::forget($hook);
        }
        $this->assertTrue($reached);
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_revoking_only_cash_view_keeps_write_permission_but_blocks_new_claims_replay_and_root_result_lookup(): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource('100', 'read-revoke-source-one');
        $input = $this->fundInput($session, $source);
        app(FundCashSession::class)->handle($this->actor, 'read-revoke-fund', $input);
        $unused = $this->confirmedSource('50', 'read-revoke-source-two');
        $permission = Permission::query()->where('code', 'cash.view')->sole();
        foreach ($this->actor->roles as $role) {
            $role->permissions()->detach($permission);
        }
        $this->assertTrue(app(Access::class)->allows($this->actor, 'cash.sessions.fund', $this->site->id));
        $this->assertTrue(app(Access::class)->allows($this->actor, 'cash.sessions.open', $this->site->id));
        $this->assertFalse(app(Access::class)->allows($this->actor, 'cash.view', $this->site->id));
        $before = $this->cashCounts();
        $claims = 0;
        $hook = 'eloquent.creating: '.RequestResult::class;
        Event::listen($hook, function (RequestResult $request) use (&$claims): void {
            if ($request->request_key === 'read-revoke-new-fund') {
                $claims++;
            }
        });
        try {
            app(FundCashSession::class)->handle($this->actor, 'read-revoke-new-fund', $this->fundInput($session->fresh(), $unused));
            $this->fail('A view-revoked operator must fail before a new funding claim is inserted.');
        } catch (AuthorizationException) {
            $this->assertSame(0, $claims);
        } finally {
            Event::forget($hook);
        }
        foreach ([
            fn () => app(FundCashSession::class)->handle($this->actor, 'read-revoke-fund', $input),
            fn () => app(CashOpeningCommand::class)->handle($this->actor, 'cash-open-one', $this->site->id,
                $this->batch->effective_business_period_id, ['opening_amount' => '0', 'cash_source_ids' => []]),
            fn () => app(RequestResultLookup::class)->handle($this->actor, ['operation' => FundCashSession::OPERATION,
                'request_key' => 'read-revoke-fund', 'site_id' => $this->site->id]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Stored session totals must require current cash.view.');
            } catch (AuthorizationException) {
                $this->assertSame($before, $this->cashCounts());
            }
        }
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => FundCashSession::OPERATION,
            'request_key' => 'read-revoke-fund', 'site_id' => $this->site->id]))->assertForbidden()->assertJsonMissingPath('posted_balance');
        $this->assertSame($before, $this->cashCounts());
        $knownReceipt = app(ConfirmCashSource::class)->handle($this->actor, 'read-revoke-source-two', [
            'site_id' => $unused->site_id, 'code' => $unused->code, 'confirmed_amount' => $unused->confirmed_amount,
            'giver_id' => $unused->giver_id, 'receiver_id' => $unused->receiver_id, 'evidence_note' => $unused->evidence_note,
        ]);
        $this->assertSame($unused->id, $knownReceipt['document_id']);
        $this->assertArrayNotHasKey('posted_balance', $knownReceipt);
    }
}

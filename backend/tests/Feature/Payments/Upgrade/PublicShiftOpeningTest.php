<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Upgrade;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\CashSourceUse;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Shifts\ShiftCommands;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\RequestResultLookup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Payments\Cash\CashTestCase;

/** Admission/atomicity tests reuse M08 fixtures; the B19 cutover dry run uses public commands separately. */
class PublicShiftOpeningTest extends CashTestCase
{
    public function test_zero_public_open_creates_one_complete_cash_origin_and_replay_keeps_original_result(): void
    {
        $this->active();
        $input = $this->publicInput();
        $result = app(ShiftCommands::class)->open($this->actor, 'b19-public-zero', $input);
        $this->assertSame('STOCK_AND_CASH', $result['operating_mode']);
        $this->assertSame(1, $result['version']);
        $this->assertSame(1, $result['cash_session']['version']);
        $this->assertSame('0', $result['cash_session']['posted_balance']);
        $this->assertSame('1', $result['cash_session']['last_sequence']);
        $this->assertSame($result['document_id'], $result['cash_session']['shift_id']);
        $this->assertSame(1, CashSession::count());
        $this->assertSame(1, CashEvent::query()->where('event_type', 'OPENING')->count());
        $this->assertSame(1, CashSourceUse::count());
        $source = $this->confirmedSource('100', 'b19-later-funding');
        $session = CashSession::query()->sole();
        app(FundCashSession::class)->handle($this->actor, 'b19-later-fund', $this->fundInput($session, $source));
        $before = $this->cashCounts();
        $replay = app(ShiftCommands::class)->open($this->actor, 'b19-public-zero', [...$input, 'responsible_user_id' => null]);
        $this->assertCommandResultSame($result, $replay);
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => 'shifts.open', 'request_key' => 'b19-public-zero', 'site_id' => $this->site->id]);
        $this->assertSame('0', $lookup['cash_session']['posted_balance']);
        $this->assertSame('100', $session->fresh()->posted_balance);
        $this->assertSame($before, $this->cashCounts());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }

    public function test_public_multiple_source_set_and_uuid_case_are_canonical_before_claiming_the_key(): void
    {
        $this->active();
        $a = $this->confirmedSource('100', 'b19-source-a');
        $b = $this->confirmedSource('200', 'b19-source-b');
        $ids = [$a->id, $b->id];
        rsort($ids, SORT_STRING);
        $input = $this->publicInput('300', array_map(strtoupper(...), $ids));
        $input['site_id'] = strtoupper($input['site_id']);
        $input['business_period_id'] = strtoupper($input['business_period_id']);
        $result = app(ShiftCommands::class)->open($this->actor, 'b19-public-set', $input);
        $this->assertSame('300', $result['cash_session']['opening_amount']);
        $this->assertSame(2, CashSourceUse::count());
        $before = $this->cashCounts();
        $replay = app(ShiftCommands::class)->open($this->actor, 'b19-public-set', $this->publicInput('300', array_reverse($ids)));
        $this->assertCommandResultSame($result, $replay);
        $request = RequestResult::query()->where('operation', 'shifts.open')->where('request_key', 'b19-public-set')->sole();
        sort($ids, SORT_STRING);
        $expected = [...$this->publicInput('300', $ids), 'responsible_user_id' => $this->actor->id];
        $this->assertSame(app(CanonicalPayload::class)->hash(['site_id' => $this->site->id, 'payload' => $expected]), $request->payload_hash);
        $this->assertSame($before, $this->cashCounts());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }

    public function test_cash_requires_explicit_opening_and_does_not_create_a_shift_or_claim_when_missing(): void
    {
        $this->active();
        $before = $this->cashCounts();
        $input = $this->publicInput();
        unset($input['opening']);
        try {
            app(ShiftCommands::class)->open($this->actor, 'b19-public-missing', $input);
            $this->fail('Cash opening must be explicit, including zero.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('opening', $error->errors());
        }
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_stock_only_full_site_rejects_cash_input_without_creating_financial_rows(): void
    {
        $this->stock();
        $before = $this->cashCounts();
        try {
            app(ShiftCommands::class)->open($this->actor, 'b19-stock-cash-input', ['site_id' => $this->site->id,
                'business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id, 'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]]);
            $this->fail('Stock-only must not accept a cash opening.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('opening', $error->errors());
        }
        $this->assertSame($before, $this->cashCounts());
    }

    #[DataProvider('rollbackBoundaries')]
    public function test_fault_after_each_opening_boundary_rolls_back_shift_source_use_event_and_claim(string $model): void
    {
        $this->active();
        $before = $this->cashCounts();
        $event = 'eloquent.created: '.$model;
        Event::listen($event, static function (): void {
            throw new RuntimeException('B19 observed opening fault.');
        });
        try {
            app(ShiftCommands::class)->open($this->actor, 'b19-public-fault', $this->publicInput());
            $this->fail('Injected fault must roll back the outer command.');
        } catch (RuntimeException $error) {
            $this->assertSame('B19 observed opening fault.', $error->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame($before, $this->cashCounts());
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value);
    }

    /** @return array<string,array{class-string}> */
    public static function rollbackBoundaries(): array
    {
        return ['shift' => [Shift::class], 'source-use' => [CashSourceUse::class], 'cash-event' => [CashEvent::class]];
    }

    public function test_disabled_runtime_blocks_new_write_without_stock_fallback_but_preserves_authorized_replay(): void
    {
        $this->active();
        $input = $this->publicInput();
        $result = app(ShiftCommands::class)->open($this->actor, 'b19-before-disable', $input);
        config(['payments.enabled' => false]);
        $before = $this->cashCounts();
        $this->domain('PAYMENTS_NOT_ENABLED', fn () => app(ShiftCommands::class)->open($this->actor, 'b19-after-disable', $input));
        $this->assertCommandResultSame($result, app(ShiftCommands::class)->open($this->actor, 'b19-before-disable', $input));
        $this->assertSame($before, $this->cashCounts());
    }

    public function test_replay_and_lookup_require_cash_read_but_do_not_require_the_old_write_permission(): void
    {
        $this->active();
        $input = $this->publicInput();
        $result = app(ShiftCommands::class)->open($this->actor, 'b19-public-acl', $input);
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'cash.sessions.open')->sole());
        $this->assertCommandResultSame($result, app(ShiftCommands::class)->open($this->actor, 'b19-public-acl', $input));
        $lookup = ['operation' => 'shifts.open', 'request_key' => 'b19-public-acl', 'site_id' => $this->site->id];
        $this->assertSame($result['cash_session']['cash_session_id'], app(RequestResultLookup::class)->handle($this->actor, $lookup)['cash_session']['cash_session_id']);
        $role->permissions()->detach(Permission::query()->where('code', 'cash.view')->sole());
        $before = $this->cashCounts();
        foreach ([fn () => app(ShiftCommands::class)->open($this->actor, 'b19-public-acl', $input), fn () => app(RequestResultLookup::class)->handle($this->actor, $lookup)] as $read) {
            try {
                $read();
                $this->fail('Current cash read access is required.');
            } catch (AuthorizationException) {
                $this->assertSame($before, $this->cashCounts());
            }
        }
    }

    /** @param list<string> $sourceIds
     * @return array<string,mixed>
     */
    private function publicInput(string $amount = '0', array $sourceIds = []): array
    {
        return ['business_period_id' => $this->batch->effective_business_period_id, 'site_id' => $this->site->id,
            'opening' => ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]];
    }
}

<?php

namespace Tests\Feature\Payments\Opening;

use App\Models\Customer;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Raw rows intentionally exercise physical constraints, not action policies. */
trait SchemaFixtures
{
    protected User $actor;

    protected Site $site;

    protected Customer $customer;

    protected string $stamp;

    protected function schemaFixture(): void
    {
        $this->assertSame('full', config('crm.schema_profile'), 'M08 tests require an isolated full-profile database.');
        $this->actor = User::factory()->create();
        $this->site = Site::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->stamp = now()->utc()->format('Y-m-d H:i:s.u');
    }

    protected function row(string $table, array $values): string
    {
        $id = $values['id'] ?? (string) Str::uuid();
        DB::table($table)->insert(['id' => $id, ...$values, 'created_at' => $this->stamp, 'updated_at' => $this->stamp]);

        return $id;
    }

    protected function account(?Customer $customer = null, ?Site $site = null): string
    {
        return $this->row('customer_site_accounts', ['customer_id' => ($customer ?? $this->customer)->id, 'site_id' => ($site ?? $this->site)->id]);
    }

    protected function batch(bool $active = false): string
    {
        $shift = Shift::factory()->closed()->create(['site_id' => $this->site->id]);
        $count = StockCount::factory()->posted()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id]);
        $snapshot = ShiftCloseSnapshot::factory()->create(['stock_count_id' => $count->id]);

        return $this->row('receivable_cutover_batches', [
            'site_id' => $this->site->id, 'code' => 'CUT-'.Str::uuid(), 'state' => $active ? 'ACTIVE' : 'LEGACY_FROZEN',
            'final_cutoff_at' => $this->stamp, 'legacy_shift_id' => $shift->id, 'legacy_business_period_id' => $shift->business_period_id,
            'legacy_close_snapshot_id' => $snapshot->id, 'legacy_basis_fingerprint' => hash('sha256', $snapshot->id),
            'source_note' => 'Schema fixture verified old-book basis', 'created_by' => $this->actor->id, 'frozen_by' => $this->actor->id, 'frozen_at' => $this->stamp,
            ...($active ? ['activation_epoch_id' => (string) Str::uuid(), 'activated_by' => $this->actor->id, 'activated_at' => $this->stamp, 'effective_business_period_id' => $shift->business_period_id] : []),
        ]);
    }

    protected function opening(string $account, string $batch, string $amount = '0', bool $finalize = false): array
    {
        $owner = DB::table('customer_site_accounts')->where('id', $account)->first();
        $document = $this->row('opening_receivables', [
            'code' => 'OPEN-'.Str::uuid(), 'account_id' => $account, 'customer_id' => $owner->customer_id, 'site_id' => $owner->site_id,
            'cutover_batch_id' => $batch, 'cutoff_at' => $this->stamp, 'legacy_basis_fingerprint' => hash('sha256', 'opening-basis'),
            'opening_amount' => $amount, 'source_note' => 'Explicit old-book confirmation', 'posted_by' => $this->actor->id, 'posted_at' => $this->stamp,
        ]);
        if (! $finalize) {
            return ['document' => $document];
        }
        $entry = $this->row('receivable_entries', [
            'account_id' => $account, 'customer_id' => $owner->customer_id, 'site_id' => $owner->site_id, 'sequence' => 1,
            'entry_type' => 'OPENING', 'signed_amount' => $amount, 'balance_before' => '0', 'balance_after' => $amount,
            'source_type' => 'OPENING_RECEIVABLE', 'source_id' => $document, 'source_leg' => 'OPENING', 'opening_receivable_id' => $document,
            'actor_id' => $this->actor->id, 'posted_at' => $this->stamp,
        ]);
        DB::table('customer_site_accounts')->where('id', $account)->update([
            'initialization_status' => 'READY', 'initialization_origin' => 'LEGACY_OPENING', 'initialized_by' => $this->actor->id,
            'initialized_at' => $this->stamp, 'cutover_batch_id' => $batch, 'opening_receivable_id' => $document,
            'balance' => $amount, 'last_sequence' => 1, 'version' => 2,
        ]);
        DB::table('opening_receivables')->where('id', $document)->update(['status' => 'POSTED']);

        return ['document' => $document, 'entry' => $entry];
    }

    protected function schemaCashSession(string $amount = '0', ?Shift $shift = null): array
    {
        $shift ??= Shift::factory()->create(['site_id' => $this->site->id, 'operating_mode' => 'STOCK_AND_CASH']);
        $id = $this->row('cash_sessions', ['site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'responsible_user_id' => $this->actor->id, 'opening_amount' => $amount, 'opened_by' => $this->actor->id, 'opened_at' => $this->stamp]);

        return ['id' => $id, 'shift' => $shift];
    }

    protected function source(string $amount, ?Shift $zeroShift = null): string
    {
        return $this->row('cash_sources', [
            'site_id' => $this->site->id, 'code' => 'SOURCE-'.Str::uuid(), 'source_kind' => $zeroShift ? 'ZERO_OPENING_COUNT' : 'MANAGER_FUNDING_RECEIPT',
            'confirmed_amount' => $amount, 'giver_id' => $zeroShift ? null : $this->actor->id, 'receiver_id' => $this->actor->id,
            'confirmed_by' => $this->actor->id, 'confirmed_at' => $this->stamp, 'evidence_note' => 'Actual receiving confirmation',
            'intended_shift_id' => $zeroShift?->id, 'intended_business_period_id' => $zeroShift?->business_period_id,
        ]);
    }

    protected function useSource(array $session, string $source, string $amount, string $purpose = 'OPENING'): string
    {
        return $this->row('cash_source_uses', ['cash_source_id' => $source, 'site_id' => $session['shift']->site_id,
            'cash_session_id' => $session['id'], 'shift_id' => $session['shift']->id, 'business_period_id' => $session['shift']->business_period_id,
            'purpose' => $purpose, 'amount' => $amount, 'actor_id' => $this->actor->id, 'posted_at' => $this->stamp]);
    }

    protected function event(array $session, string $amount, ?string $use = null, int $sequence = 1): string
    {
        return $this->row('cash_events', ['cash_session_id' => $session['id'], 'site_id' => $session['shift']->site_id,
            'shift_id' => $session['shift']->id, 'business_period_id' => $session['shift']->business_period_id, 'sequence' => $sequence,
            'event_type' => $use ? 'FUNDING' : 'OPENING', 'signed_amount' => $amount,
            'source_type' => $use ? 'CASH_SOURCE_USE' : 'CASH_SESSION', 'source_id' => $use ?? $session['id'], 'cash_source_use_id' => $use,
            'actor_id' => $this->actor->id, 'event_at' => $this->stamp, 'posted_at' => $this->stamp]);
    }

    protected function reject(Closure $write, int $errno): void
    {
        try {
            DB::transaction($write);
            $this->fail('Physical M08 constraint must reject this write.');
        } catch (QueryException $error) {
            $this->assertSame($errno, (int) $error->errorInfo[1], $error->getMessage());
        }
    }
}

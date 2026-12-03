<?php

namespace Tests\Feature\Payments\Cash;

use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\Role;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Payments\Opening\OpeningTestCase;
use Tests\Support\CashOpeningCommand;

abstract class CashTestCase extends OpeningTestCase
{
    protected function beforeRefreshingDatabase(): void
    {
        if (config('crm.schema_profile') !== 'full') {
            throw new LogicException('Cash integration requires its isolated full-profile database.');
        }
        parent::beforeRefreshingDatabase();
    }

    protected function confirmedSource(string $amount = '100000', string $key = 'cash-source-one'): CashSource
    {
        $giver = User::factory()->create();
        $giver->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $giver->sites()->attach($this->site);
        $result = app(ConfirmCashSource::class)->handle($this->actor, $key, ['site_id' => $this->site->id, 'code' => strtoupper($key),
            'confirmed_amount' => $amount, 'giver_id' => $giver->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Đã đếm và nhận tiền mặt từ quản lý.']);

        return CashSource::query()->findOrFail($result['document_id']);
    }

    /** @param list<string> $sourceIds */
    protected function openCash(string $amount = '0', array $sourceIds = [], string $key = 'cash-open-one'): CashSession
    {
        $result = app(CashOpeningCommand::class)->handle($this->actor, $key, $this->site->id, $this->batch->effective_business_period_id,
            ['opening_amount' => $amount, 'cash_source_ids' => $sourceIds]);

        return CashSession::query()->findOrFail($result['cash_session_id']);
    }

    /** @return array<string,mixed> */
    protected function fundInput(CashSession $session, CashSource $source): array
    {
        return ['site_id' => $session->site_id, 'shift_id' => $session->shift_id, 'cash_session_id' => $session->id,
            'version' => $session->version, 'cash_source_id' => $source->id];
    }

    /** @return array<string,int> */
    protected function cashCounts(): array
    {
        $counts = [];
        foreach (['cash_sources', 'cash_sessions', 'cash_source_uses', 'cash_events', 'request_results', 'audit_logs', 'shifts',
            'stock_events', 'stock_movements', 'stock_balances', 'receivable_entries', 'customer_site_accounts'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}

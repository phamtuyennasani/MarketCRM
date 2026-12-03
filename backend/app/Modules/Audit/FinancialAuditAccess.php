<?php

namespace App\Modules\Audit;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Identity\Access;

/** Additional current reads for shared audit rows; never queries payments tables. */
final class FinancialAuditAccess
{
    public function __construct(private Access $access) {}

    public function mayRead(User $actor, AuditLog $entry): bool
    {
        $cash = false;
        $receivables = false;
        foreach (['operation', 'action'] as $field) {
            $name = (string) $entry->getAttribute($field);
            $cash = $cash || str_starts_with($name, 'cash.');
            $receivables = $receivables || str_starts_with($name, 'receivables.') || str_starts_with($name, 'payments.');
        }
        foreach (['before_data', 'after_data'] as $field) {
            $data = $entry->getAttribute($field);
            if (is_array($data)) {
                $kinds = $this->classify($data);
                $cash = $cash || $kinds['cash'];
                $receivables = $receivables || $kinds['receivables'];
            }
        }
        if (! $cash && ! $receivables) {
            return true;
        }
        $siteId = $entry->getAttribute('site_id');
        if (config('crm.schema_profile') !== 'full' || ! is_string($siteId)) {
            return false;
        }

        return (! $cash || $this->access->allows($actor, 'cash.view', $siteId))
            && (! $receivables || $this->access->allows($actor, 'payments.view', $siteId));
    }

    /** Mixed sale/shift audits can contain nested settlement or cash snapshots.
     * @param  array<array-key,mixed>  $data
     * @return array{cash:bool,receivables:bool}
     */
    private function classify(array $data): array
    {
        $cash = false;
        $receivables = false;
        foreach ($data as $key => $value) {
            $cash = $cash || in_array($key, ['cash_session_id', 'cash_event_id', 'cash_source_id', 'cash_source_use_id', 'posted_balance', 'cash_balance', 'opening_cash_amount'], true);
            $receivables = $receivables || in_array($key, ['account_id', 'opening_receivable_id', 'adjustment_id', 'initialization_status', 'provenance_id',
                'debt_before', 'debt_after', 'old_debt', 'new_debt', 'paid_current', 'paid_old_debt', 'settlement_snapshot', 'settlement'], true);
            if ($key === 'operating_mode' && $value === 'STOCK_AND_CASH') {
                $cash = $receivables = true;
            }
            if ($key === 'payment_status' && is_string($value) && $value !== 'UNKNOWN_PRE_CUTOVER') {
                $receivables = true;
            }
            if (is_array($value)) {
                $nested = $this->classify($value);
                $cash = $cash || $nested['cash'];
                $receivables = $receivables || $nested['receivables'];
            }
        }

        return ['cash' => $cash, 'receivables' => $receivables];
    }
}

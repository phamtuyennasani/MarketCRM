<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_PHASE = '((status=\'PENDING_REVIEW\' AND version=1 AND posting_shift_id IS NULL AND posting_period_id IS NULL AND posting_cash_session_id IS NULL AND approved_by IS NULL AND approve_request_result_id IS NULL AND approved_at IS NULL AND approval_manifest IS NULL AND normalized_approval IS NULL AND evidence_refs IS NULL AND evidence_note IS NULL AND confirmed_remaining_paid_amount IS NULL AND confirmed_remaining_unpaid_amount IS NULL AND confirmed_paid_amount IS NULL AND confirmed_unpaid_amount IS NULL AND refund_amount IS NULL AND debt_cancel_amount IS NULL AND effective_sale_total IS NULL AND prior_refund_amount IS NULL AND prior_debt_cancel_amount IS NULL AND posted_at IS NULL AND debt_entry_id IS NULL AND refund_obligation_id IS NULL AND debt_signed_amount IS NULL AND effective_paid_amount IS NULL AND effective_credit_amount IS NULL AND account_balance_before IS NULL AND account_balance_after IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND account_sequence_before IS NULL AND account_sequence_after IS NULL AND effective_source_version IS NULL AND legacy_opening_amount IS NULL AND legacy_sale_unpaid_cap IS NULL AND legacy_prior_sale_debt_cancel IS NULL AND legacy_prior_opening_debt_cancel IS NULL AND opening_receivable_id IS NULL AND legacy_evidence_note IS NULL AND beneficiary_kind IS NULL AND beneficiary_key IS NULL AND recipient_reference IS NULL) OR (status IN (\'POSTING\',\'APPROVED_PENDING_PAYOUT\',\'SETTLED\') AND posting_shift_id IS NOT NULL AND posting_period_id IS NOT NULL AND posting_cash_session_id IS NOT NULL AND approved_by IS NOT NULL AND approve_request_result_id IS NOT NULL AND approved_at IS NOT NULL AND approval_manifest IS NOT NULL AND normalized_approval IS NOT NULL AND evidence_refs IS NOT NULL AND evidence_note IS NOT NULL AND confirmed_remaining_paid_amount IS NOT NULL AND confirmed_remaining_unpaid_amount IS NOT NULL AND confirmed_paid_amount IS NOT NULL AND confirmed_unpaid_amount IS NOT NULL AND refund_amount IS NOT NULL AND debt_cancel_amount IS NOT NULL AND effective_sale_total IS NOT NULL AND prior_refund_amount IS NOT NULL AND prior_debt_cancel_amount IS NOT NULL AND JSON_TYPE(approval_manifest)=\'OBJECT\' AND JSON_TYPE(normalized_approval)=\'OBJECT\' AND JSON_TYPE(evidence_refs)=\'ARRAY\' AND CHAR_LENGTH(TRIM(evidence_note))>0 AND ((status=\'POSTING\' AND version=1 AND posted_at IS NULL) OR (version=2 AND posted_at IS NOT NULL AND ((refund_amount>0 AND status=\'APPROVED_PENDING_PAYOUT\' AND refund_obligation_id IS NOT NULL) OR (refund_amount=0 AND status=\'SETTLED\' AND refund_obligation_id IS NULL)) AND ((debt_cancel_amount>0 AND debt_entry_id IS NOT NULL) OR (debt_cancel_amount=0 AND debt_entry_id IS NULL))))))';

    private const DEBT_FIRST_PHASE = '(source_kind=\'RETURN\' AND status IN (\'POSTING\',\'APPROVED_PENDING_PAYOUT\',\'SETTLED\') AND posting_shift_id IS NOT NULL AND posting_period_id IS NOT NULL AND posting_cash_session_id IS NOT NULL AND approved_by IS NOT NULL AND approved_by=created_by AND approve_request_result_id IS NOT NULL AND approve_request_result_id=create_request_result_id AND approved_at IS NOT NULL AND approval_manifest IS NOT NULL AND JSON_TYPE(approval_manifest)=\'OBJECT\' AND normalized_approval IS NULL AND evidence_refs IS NULL AND evidence_note IS NULL AND confirmed_remaining_paid_amount IS NULL AND confirmed_remaining_unpaid_amount IS NULL AND confirmed_paid_amount IS NULL AND confirmed_unpaid_amount IS NULL AND refund_amount IS NOT NULL AND debt_cancel_amount IS NOT NULL AND effective_sale_total IS NOT NULL AND prior_refund_amount IS NOT NULL AND prior_debt_cancel_amount IS NOT NULL AND ((status=\'POSTING\' AND version=1 AND posted_at IS NULL) OR (version=2 AND posted_at IS NOT NULL AND ((refund_amount>0 AND status=\'APPROVED_PENDING_PAYOUT\' AND refund_obligation_id IS NOT NULL) OR (refund_amount=0 AND status=\'SETTLED\' AND refund_obligation_id IS NULL)) AND ((debt_cancel_amount>0 AND debt_entry_id IS NOT NULL) OR (debt_cancel_amount=0 AND debt_entry_id IS NULL)))))';

    private const LEGACY_MONEY = 'status=\'PENDING_REVIEW\' OR (confirmed_remaining_paid_amount>=0 AND confirmed_remaining_unpaid_amount>=0 AND confirmed_paid_amount>=0 AND confirmed_unpaid_amount>=0 AND refund_amount=confirmed_paid_amount AND debt_cancel_amount=confirmed_unpaid_amount AND refund_amount+debt_cancel_amount=return_value AND effective_sale_total>=0 AND prior_refund_amount>=0 AND prior_debt_cancel_amount>=0 AND confirmed_remaining_paid_amount+confirmed_remaining_unpaid_amount=effective_sale_total-prior_refund_amount-prior_debt_cancel_amount AND refund_amount<=confirmed_remaining_paid_amount AND debt_cancel_amount<=confirmed_remaining_unpaid_amount AND ((basis_kind=\'CHECKOUT\' AND effective_paid_amount IS NOT NULL AND effective_credit_amount IS NOT NULL AND effective_paid_amount>=0 AND effective_credit_amount>=0 AND effective_paid_amount+effective_credit_amount=effective_sale_total AND prior_debt_cancel_amount+debt_cancel_amount<=effective_credit_amount AND confirmed_remaining_unpaid_amount<=effective_credit_amount-prior_debt_cancel_amount AND confirmed_remaining_paid_amount>=GREATEST(0,effective_paid_amount-prior_refund_amount)) OR (basis_kind=\'LEGACY\' AND effective_paid_amount IS NULL AND effective_credit_amount IS NULL)))';

    private const DEBT_FIRST_MONEY = '(refund_amount>=0 AND debt_cancel_amount>=0 AND refund_amount+debt_cancel_amount=return_value AND effective_sale_total>=0 AND prior_refund_amount>=0 AND prior_debt_cancel_amount>=0 AND ((basis_kind=\'CHECKOUT\' AND effective_paid_amount IS NOT NULL AND effective_credit_amount IS NOT NULL AND effective_paid_amount>=0 AND effective_credit_amount>=0 AND effective_paid_amount+effective_credit_amount=effective_sale_total) OR (basis_kind=\'LEGACY\' AND effective_paid_amount IS NULL AND effective_credit_amount IS NULL)))';

    private const LEGACY_ACCOUNT = 'status=\'PENDING_REVIEW\' OR ((debt_cancel_amount=0 AND debt_entry_id IS NULL AND account_balance_before IS NULL AND account_balance_after IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND account_sequence_before IS NULL AND account_sequence_after IS NULL AND debt_signed_amount IS NULL) OR (debt_cancel_amount>0 AND account_id IS NOT NULL AND customer_id IS NOT NULL AND account_balance_before IS NOT NULL AND account_balance_after IS NOT NULL AND account_version_before IS NOT NULL AND account_version_after IS NOT NULL AND account_sequence_before IS NOT NULL AND account_sequence_after IS NOT NULL AND debt_signed_amount IS NOT NULL AND debt_signed_amount=-debt_cancel_amount AND account_balance_before>=debt_cancel_amount AND account_balance_after=account_balance_before-debt_cancel_amount AND account_balance_after>=0 AND account_version_before>=1 AND account_version_before<4294967295 AND account_version_after=account_version_before+1 AND account_sequence_before<18446744073709551615 AND account_sequence_after>account_sequence_before AND account_sequence_after-account_sequence_before=1))';

    private const DEBT_FIRST_ACCOUNT = '((customer_id IS NULL AND account_id IS NULL AND debt_cancel_amount=0 AND debt_entry_id IS NULL AND account_balance_before IS NULL AND account_balance_after IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND account_sequence_before IS NULL AND account_sequence_after IS NULL AND debt_signed_amount IS NULL) OR (customer_id IS NOT NULL AND account_id IS NOT NULL AND debt_cancel_amount=0 AND debt_entry_id IS NULL AND debt_signed_amount IS NULL AND account_balance_before IS NOT NULL AND account_balance_after IS NOT NULL AND account_balance_before>=0 AND account_balance_after=account_balance_before AND (account_balance_before=0 OR refund_amount=0) AND account_version_before IS NOT NULL AND account_version_after IS NOT NULL AND account_version_before>=1 AND account_version_after=account_version_before AND account_sequence_before IS NOT NULL AND account_sequence_after IS NOT NULL AND account_sequence_after=account_sequence_before) OR (customer_id IS NOT NULL AND account_id IS NOT NULL AND debt_cancel_amount>0 AND account_balance_before IS NOT NULL AND account_balance_after IS NOT NULL AND account_version_before IS NOT NULL AND account_version_after IS NOT NULL AND account_sequence_before IS NOT NULL AND account_sequence_after IS NOT NULL AND debt_signed_amount IS NOT NULL AND debt_signed_amount=-debt_cancel_amount AND account_balance_before>=debt_cancel_amount AND account_balance_after=account_balance_before-debt_cancel_amount AND account_balance_after>=0 AND (refund_amount=0 OR account_balance_after=0) AND account_version_before>=1 AND account_version_before<4294967295 AND account_version_after=account_version_before+1 AND account_sequence_before<18446744073709551615 AND account_sequence_after>account_sequence_before AND account_sequence_after-account_sequence_before=1))';

    private const LEGACY_OPENING = 'status=\'PENDING_REVIEW\' OR ((basis_kind=\'LEGACY\' AND debt_cancel_amount>0 AND opening_receivable_id IS NOT NULL AND legacy_opening_amount IS NOT NULL AND legacy_sale_unpaid_cap IS NOT NULL AND legacy_prior_sale_debt_cancel IS NOT NULL AND legacy_prior_opening_debt_cancel IS NOT NULL AND legacy_evidence_note IS NOT NULL AND CHAR_LENGTH(TRIM(legacy_evidence_note))>0 AND legacy_opening_amount>=0 AND legacy_sale_unpaid_cap>=0 AND legacy_prior_sale_debt_cancel>=0 AND legacy_prior_opening_debt_cancel>=0 AND legacy_prior_sale_debt_cancel+debt_cancel_amount<=legacy_sale_unpaid_cap AND legacy_prior_opening_debt_cancel+debt_cancel_amount<=legacy_opening_amount) OR ((basis_kind<>\'LEGACY\' OR debt_cancel_amount=0) AND opening_receivable_id IS NULL AND legacy_opening_amount IS NULL AND legacy_sale_unpaid_cap IS NULL AND legacy_prior_sale_debt_cancel IS NULL AND legacy_prior_opening_debt_cancel IS NULL AND legacy_evidence_note IS NULL))';

    private const DEBT_FIRST_OPENING = '(opening_receivable_id IS NULL AND legacy_opening_amount IS NULL AND legacy_sale_unpaid_cap IS NULL AND legacy_prior_sale_debt_cancel IS NULL AND legacy_prior_opening_debt_cancel IS NULL AND legacy_evidence_note IS NULL)';

    public function up(): void
    {
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->string('settlement_policy', 24)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->default('LEGACY_MANUAL_SPLIT')
                ->after('basis_kind');
        });

        DB::statement('ALTER TABLE return_financial_resolutions DROP CHECK rfr_phase_check, DROP CHECK rfr_money_check, DROP CHECK rfr_account_check, DROP CHECK rfr_legacy_check');

        $this->check('return_financial_resolutions', 'rfr_policy_check', "settlement_policy IN ('LEGACY_MANUAL_SPLIT','DEBT_FIRST')");
        $this->check('return_financial_resolutions', 'rfr_phase_check', "(settlement_policy='LEGACY_MANUAL_SPLIT' AND (".self::LEGACY_PHASE.")) OR (settlement_policy='DEBT_FIRST' AND ".self::DEBT_FIRST_PHASE.')');
        $this->check('return_financial_resolutions', 'rfr_money_check', "(settlement_policy='LEGACY_MANUAL_SPLIT' AND (".self::LEGACY_MONEY.")) OR (settlement_policy='DEBT_FIRST' AND ".self::DEBT_FIRST_MONEY.')');
        $this->check('return_financial_resolutions', 'rfr_account_check', "(settlement_policy='LEGACY_MANUAL_SPLIT' AND (".self::LEGACY_ACCOUNT.")) OR (settlement_policy='DEBT_FIRST' AND ".self::DEBT_FIRST_ACCOUNT.')');
        $this->check('return_financial_resolutions', 'rfr_legacy_check', "(settlement_policy='LEGACY_MANUAL_SPLIT' AND (".self::LEGACY_OPENING.")) OR (settlement_policy='DEBT_FIRST' AND ".self::DEBT_FIRST_OPENING.')');
    }

    public function down(): void
    {
        if (DB::table('return_financial_resolutions')->where('settlement_policy', '<>', 'LEGACY_MANUAL_SPLIT')->exists()) {
            throw new RuntimeException('Refuse downgrade while DEBT_FIRST return financial resolutions exist.');
        }

        DB::statement('ALTER TABLE return_financial_resolutions DROP CHECK rfr_policy_check, DROP CHECK rfr_phase_check, DROP CHECK rfr_money_check, DROP CHECK rfr_account_check, DROP CHECK rfr_legacy_check');

        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropColumn('settlement_policy');
        });

        $this->check('return_financial_resolutions', 'rfr_phase_check', self::LEGACY_PHASE);
        $this->check('return_financial_resolutions', 'rfr_money_check', self::LEGACY_MONEY);
        $this->check('return_financial_resolutions', 'rfr_account_check', self::LEGACY_ACCOUNT);
        $this->check('return_financial_resolutions', 'rfr_legacy_check', self::LEGACY_OPENING);
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement('ALTER TABLE '.$table.' ADD CONSTRAINT '.$name.' CHECK ('.$expression.')');
    }
};

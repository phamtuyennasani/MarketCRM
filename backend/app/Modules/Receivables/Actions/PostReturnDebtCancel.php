<?php

declare(strict_types=1);

namespace App\Modules\Receivables\Actions;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Sources\ReturnFinancialSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Receivables\Sources\ReceivableSourceRegistry;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;

/** Internal typed source writer. The parent owns sorted locks and finalizes the source backlink. */
final class PostReturnDebtCancel
{
    public function __construct(private ReturnFinancialSourceProof $proof, private PaymentRuntime $runtime, private Access $access, private Clock $clock,
        private ReceivableSourceRegistry $registry) {}

    public function post(User $actor, string $resolutionId): ReceivableEntry
    {
        Guard::check(DB::transactionLevel() > 0, 'REFUND_POSTING_CONTEXT');
        $source = $this->registry->returnResolution($resolutionId, true);
        $this->runtime->active($source->site_id);
        $isDebtFirst = $source->settlement_policy === 'DEBT_FIRST';
        $permissions = $isDebtFirst
            ? ['payments.view', 'sales.return', 'sales.view']
            : ['payments.view', 'refund.approve', 'sales.view'];
        foreach ($permissions as $permission) {
            $this->access->authorize($actor, $permission, $source->site_id);
        }
        $shift = Shift::query()->whereKey($source->posting_shift_id)->lockForUpdate()->firstOrFail();
        $cash = CashSession::query()->whereKey($source->posting_cash_session_id)->lockForUpdate()->firstOrFail();
        Guard::check($source->approved_by === $actor->id && $shift->site_id === $source->site_id && $shift->status === 'OPEN'
            && $shift->operating_mode === 'STOCK_AND_CASH' && $shift->business_period_id === $source->posting_period_id
            && $cash->site_id === $source->site_id && $cash->shift_id === $shift->id && $cash->business_period_id === $shift->business_period_id
            && $cash->state === 'OPEN', 'REFUND_POSTING_SCOPE');
        $request = RequestResult::query()->whereKey($source->approve_request_result_id)->lockForUpdate()->firstOrFail();
        $operation = $isDebtFirst ? ReceiveSaleReturn::OPERATION : RefundCommandResult::APPROVE;
        $context = new CommandContext($actor->id, $operation, $request->request_key, $source->site_id);
        $leg = $this->proof->postingEntry($resolutionId, $context, DB::connection()->getName());
        $account = CustomerSiteAccount::query()->whereKey($leg['account_id'])->lockForUpdate()->firstOrFail();
        Guard::check($account->site_id === $leg['site_id'] && $account->customer_id === $leg['customer_id']
            && $account->balance === $leg['balance_before'] && $account->version === $leg['version_before']
            && $account->last_sequence === $leg['sequence_before'], 'RETURN_ACCOUNT_CHANGED');
        $entry = ReceivableEntry::query()->create([
            'account_id' => $leg['account_id'], 'customer_id' => $leg['customer_id'], 'site_id' => $leg['site_id'],
            'sequence' => $leg['sequence_after'], 'entry_type' => 'RETURN_DEBT_CANCEL', 'signed_amount' => $leg['signed_amount'],
            'balance_before' => $leg['balance_before'], 'balance_after' => $leg['balance_after'],
            'source_type' => 'RETURN_FINANCIAL_RESOLUTION', 'source_id' => $source->id, 'source_leg' => 'RETURN_DEBT_CANCEL',
            'return_financial_resolution_id' => $source->id, 'actor_id' => $actor->id,
            'shift_id' => $leg['shift_id'], 'business_period_id' => $leg['business_period_id'], 'posted_at' => $this->clock->now(),
        ]);
        $account->fill(['balance' => $leg['balance_after'], 'version' => $leg['version_after'], 'last_sequence' => $leg['sequence_after']])->save();

        return $entry;
    }
}

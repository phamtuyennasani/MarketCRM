<?php

declare(strict_types=1);

namespace App\Modules\Receivables\Actions;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Sources\CorrectionChainProof;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Receivables\Sources\ReceivableSourceRegistry;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Internal typed-effect writer. Parent action owns all sorted locks and finalizes the backlink. */
final class PostCorrectionEntry
{
    public function __construct(private ReceivableSourceRegistry $registry, private PaymentRuntime $runtime, private Access $access,
        private ReceiptGraphReader $graphs, private CorrectionChainProof $chains, private CorrectionSourceProof $sources, private Clock $clock) {}

    public function post(User $actor, string $effectId): ReceivableEntry
    {
        $this->runtime->assertFull();
        $db = DB::connection();
        if ($db->transactionLevel() < 1) {
            throw new LogicException('Correction entry requires the owning outer business transaction.');
        }
        $name = $db->getName();
        $observed = $this->registry->correctionEffect($effectId, connection: $name);
        $site = Site::on($name)->whereKey($observed->site_id)->lockForUpdate()->firstOrFail();
        Guard::check($site->is_active && $site->opening_status === 'READY_TO_OPERATE', 'CORRECTION_SITE_NOT_READY');
        $this->runtime->active($site->id);
        $this->access->authorize($actor, 'payments.view', $site->id);
        $this->access->authorize($actor, 'payments.correct', $site->id);
        $source = SettlementCorrection::on($name)->whereKey($observed->correction_id)->firstOrFail();
        if ($source->receipt_kind === 'CHECKOUT') {
            $this->access->authorize($actor, 'sales.view', $site->id);
        }
        $shift = Shift::on($name)->whereKey($source->posting_shift_id)->lockForUpdate()->firstOrFail();
        $cash = CashSession::on($name)->whereKey($source->posting_cash_session_id)->lockForUpdate()->firstOrFail();
        Guard::check($shift->site_id === $site->id && $shift->business_period_id === $source->posting_period_id && $shift->status === 'OPEN'
            && $shift->operating_mode === 'STOCK_AND_CASH' && $cash->site_id === $site->id && $cash->shift_id === $shift->id
            && $cash->business_period_id === $shift->business_period_id && $cash->state === 'OPEN', 'CORRECTION_POSTING_SCOPE');
        Customer::on($name)->whereKey($observed->customer_id)->lockForUpdate()->firstOrFail();
        $account = CustomerSiteAccount::on($name)->whereKey($observed->account_id)->lockForUpdate()->firstOrFail();
        $effect = $this->registry->correctionEffect($effectId, true, $name);
        Guard::check($effect->getRawOriginal() === $observed->getRawOriginal() && $source->approved_by === $actor->id
            && $source->site_id === $site->id, 'CORRECTION_STAGED_EFFECT');
        $request = RequestResult::on($name)->whereKey($source->approve_request_result_id)->lockForUpdate()->firstOrFail();
        $context = new CommandContext($actor->id, CorrectionSourceProof::APPROVE, $request->request_key, $site->id);
        $claim = $this->graphs->currentClaim($context, $name);
        $graph = $this->graphs->read($source->receipt_id, $name, true);
        $before = $this->chains->beforePosting($graph, $claim, $source->id);
        $headers = Guard::indexed($graph->corrections);
        $leg = $this->sources->postingEffect($headers[$source->id], $before, $graph, $claim, $effectId);
        $entry = ReceivableEntry::on($name)->create([
            'account_id' => $leg['account_id'], 'customer_id' => $leg['customer_id'], 'site_id' => $site->id,
            'sequence' => $leg['sequence_after'], 'entry_type' => 'CORRECTION', 'signed_amount' => $leg['signed_amount'],
            'balance_before' => $leg['balance_before'], 'balance_after' => $leg['balance_after'],
            'source_type' => 'SETTLEMENT_CORRECTION', 'source_id' => $source->id, 'source_leg' => 'ACCOUNT_EFFECT:'.$leg['line_no'],
            'settlement_correction_id' => $source->id, 'settlement_correction_effect_id' => $effect->id, 'correction_effect_no' => $leg['line_no'],
            'actor_id' => $actor->id, 'shift_id' => $source->posting_shift_id, 'business_period_id' => $source->posting_period_id,
            'posted_at' => $this->clock->now(),
        ]);
        $account->fill(['balance' => $leg['balance_after'], 'version' => $leg['version_after'], 'last_sequence' => $leg['sequence_after']])->save();

        return $entry;
    }
}

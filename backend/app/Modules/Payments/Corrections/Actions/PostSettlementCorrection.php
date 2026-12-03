<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Actions;

use App\Models\CorrectionRefundSource;
use App\Models\RefundObligation;
use App\Models\SettlementCorrection;
use App\Models\SettlementCorrectionAccountEffect;
use App\Models\SettlementCorrectionPosting;
use App\Models\SettlementCorrectionRoot;
use App\Models\SettlementCorrectionSegment;
use App\Models\User;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Services\CorrectionContext;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\Corrections\Sources\CorrectionChainProof;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Receivables\Actions\PostEntry;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Brick\Math\BigInteger;
use Illuminate\Support\Str;

/** Internal finalizer inside the approval's one outer transaction. No receipt/event/snapshot rewrite. */
final class PostSettlementCorrection
{
    public function __construct(private PostEntry $entries, private CorrectionChainProof $proof,
        private EffectiveReceiptState $effective, private Clock $clock, private RefundNotifications $refundNotifications) {}

    /** @param array<string,mixed> $plan */
    public function post(User $actor, SettlementCorrection $source, CorrectionRequestData $request,
        CorrectionContext $context, array $plan, string $claimId, string $fingerprint, CommandContext $command): SettlementCorrection
    {
        $now = $this->clock->now();
        $revision = $context->source->body['source_version'] + 1;
        $segments = [];
        $refund = null;
        $obligation = null;
        $createdObligation = null;
        foreach ($plan['groups'] as $index => $group) {
            $segment = [...$group, 'id' => (string) Str::uuid7(), 'root_id' => $source->root_id, 'correction_id' => $source->id,
                'receipt_id' => $source->receipt_id, 'site_id' => $source->site_id, 'revision' => $revision,
                'line_no' => $index + 1, 'origin_revision' => 1, 'receipt_component_id' => null, 'status' => 'POSTED'];
            if ($group['kind'] === 'REFUND_PAYABLE' && $group['correction_refund_source_id'] === null) {
                $refundId = (string) Str::uuid7();
                $segment['correction_refund_source_id'] = $refundId;
                $refund = ['id' => $refundId, 'correction_id' => $source->id, 'root_id' => $source->root_id,
                    'receipt_id' => $source->receipt_id, 'site_id' => $source->site_id, 'segment_id' => $segment['id'],
                    'segment_kind' => 'REFUND_PAYABLE', 'customer_id' => $group['customer_id'],
                    'recipient_reference' => $group['recipient_reference'], 'beneficiary_kind' => $group['beneficiary_kind'],
                    'beneficiary_key' => $group['beneficiary_key'], 'amount' => $group['amount']];
                $obligation = ['id' => (string) Str::uuid7(), 'source_type' => 'CORRECTION', 'source_id' => $source->id,
                    'correction_refund_source_id' => $refundId, 'site_id' => $source->site_id, 'sale_id' => $source->sale_id,
                    'receipt_kind' => $source->receipt_kind, 'customer_id' => $group['customer_id'],
                    'recipient_reference' => $group['recipient_reference'], 'beneficiary_kind' => $group['beneficiary_kind'],
                    'beneficiary_key' => $group['beneficiary_key'], 'approved_amount' => $group['amount'], 'paid_amount' => '0',
                    'remaining_amount' => $group['amount'], 'reserved_amount' => '0', 'version' => 1,
                    'status' => 'APPROVED_PENDING_PAYOUT', 'approved_by' => $actor->id,
                    'approved_at' => $now->format('Y-m-d H:i:s.u'), 'request_result_id' => $claimId];
            }
            $segments[] = $segment;
        }
        $refunds = $context->source->body['refunds'];
        $obligations = $context->source->body['obligations'];
        if ($refund !== null && $obligation !== null) {
            $refunds[] = $refund;
            $obligations[] = $obligation;
        }
        $after = $this->proof->resultSnapshot($context->source,
            ['id' => $source->id, 'result_source_version' => $revision], $segments, $refunds, $obligations, $plan);
        $fields = ['status' => 'POSTING', 'result_source_version' => $revision,
            'posting_shift_id' => $context->shift->id, 'posting_period_id' => $context->shift->business_period_id,
            'posting_cash_session_id' => $context->cash->id, 'posting_manifest' => $context->manifest($actor, $request),
            'after_manifest' => $after->manifest(), 'approved_by' => $actor->id, 'approved_at' => $now,
            'approve_request_result_id' => $claimId, 'preview_fingerprint' => $fingerprint,
            'sale_total' => $source->receipt_kind === 'CHECKOUT' ? $plan['money']['sale_total'] : null,
            'cash_projection_applied' => $plan['cash_projection_applied'], 'cash_delta' => $plan['retained_delta'],
            'cash_effect_session_id' => $plan['cash_projection_applied'] ? $context->cash->id : null,
            'cash_version_before' => $plan['cash_projection_applied'] ? $context->cash->version : null,
            'cash_version_after' => $plan['cash_projection_applied'] ? $plan['limits']['cash_version_after'] : null,
            'projection_before' => $plan['cash_projection_applied'] ? $context->cash->posted_balance : null,
            'projection_after' => $plan['cash_projection_applied'] ? $plan['limits']['cash_balance_after'] : null];
        foreach (['amount_tendered', 'change', 'retained', 'current_sale', 'debt_collection', 'refund', 'paid', 'credit'] as $field) {
            $fields[$field.'_before'] = $context->source->body['money'][$field];
            $fields[$field.'_after'] = $plan['money'][$field];
        }
        foreach (['retained', 'current_sale', 'debt_collection', 'refund'] as $field) {
            $fields[$field.'_delta'] = (string) BigInteger::of($plan['money'][$field])->minus($context->source->body['money'][$field]);
        }
        $source->fill($fields)->save();
        // Stage both immediate-FK cycles, then fill their typed back references once.
        $stagedSegments = [];
        foreach ($segments as $segment) {
            $staged = [...$segment, 'status' => 'POSTING'];
            if ($refund !== null && $segment['id'] === $refund['segment_id']) {
                $staged['correction_refund_source_id'] = null;
            }
            $stagedSegments[$segment['id']] = SettlementCorrectionSegment::query()->create($staged);
        }
        if ($refund !== null && $obligation !== null) {
            CorrectionRefundSource::query()->create($refund);
            $createdObligation = RefundObligation::query()->create([...$obligation, 'settlement_correction_id' => $source->id]);
        }
        $effects = [];
        foreach ($plan['effects'] as $index => $effect) {
            $effects[] = SettlementCorrectionAccountEffect::query()->create([...$effect,
                'correction_id' => $source->id, 'root_id' => $source->root_id, 'receipt_id' => $source->receipt_id,
                'line_no' => $index + 1, 'site_id' => $source->site_id,
                'posting_shift_id' => $context->shift->id, 'posting_period_id' => $context->shift->business_period_id, 'entry_id' => null]);
        }
        foreach ($effects as $effect) {
            $entry = $this->entries->postCorrection($actor, $effect->id);
            $effect->fill(['entry_id' => $entry->id])->save();
        }
        if ($plan['cash_projection_applied']) {
            $context->cash->fill(['posted_balance' => $plan['limits']['cash_balance_after'],
                'version' => $plan['limits']['cash_version_after']])->save();
        }
        foreach ($segments as $segment) {
            $stagedSegments[$segment['id']]->fill(['status' => 'POSTED',
                'correction_refund_source_id' => $segment['correction_refund_source_id']])->save();
        }
        // A marker may reference only a POSTED header. It and the root tip remain uncommitted together.
        $source->fill(['status' => 'POSTED', 'version' => $source->version + 1, 'posted_at' => $now])->save();
        SettlementCorrectionPosting::query()->create(['correction_id' => $source->id, 'root_id' => $source->root_id,
            'receipt_id' => $source->receipt_id, 'site_id' => $source->site_id, 'source_version' => $source->source_version,
            'result_source_version' => $revision, 'correction_status' => 'POSTED', 'posted_at' => $now]);
        $root = SettlementCorrectionRoot::query()->whereKey($source->root_id)->lockForUpdate()->firstOrFail();
        $root->fill(['source_version' => $revision, 'latest_correction_id' => $source->id, 'manifest_fingerprint' => $after->fingerprint])->save();
        $this->effective->assertPosting($source->receipt_id, $command);
        if ($createdObligation !== null) {
            $this->refundNotifications->available($createdObligation, $command);
        }

        return $source;
    }
}

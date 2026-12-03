<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Queries;

use App\Models\PaymentReceipt;
use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Data\ReceiptGraph;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Modules\Payments\Refunds\Sources\ObligationCreationFacts;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Support\Commands\CommandContext;
use Illuminate\Database\DatabaseManager;

/** Read-only queries. Caller supplies one ReadSnapshot or an already-owned write transaction. */
final class DatabaseReceiptGraphReader implements ReceiptGraphReader
{
    public function __construct(private DatabaseManager $database, private PaymentSourceProof $originalProof, private ObligationCreationFacts $creations) {}

    public function currentClaim(CommandContext $context, string $connection): CurrentCorrectionClaim
    {
        $db = $this->database->connection($connection);
        Guard::check($db->transactionLevel() > 0, 'CORRECTION_SNAPSHOT_REQUIRED');
        $rows = $db->table('request_results')->where('operation', $context->operation)->where('request_key', $context->requestKey)
            ->orderBy('id')->lockForUpdate()->get();
        Guard::check($rows->count() === 1, 'CORRECTION_CURRENT_CLAIM');

        return CurrentCorrectionClaim::fromRow($this->normalize((array) $rows->first()), $context);
    }

    public function read(string $receiptId, string $connection, bool $lock = false): ReceiptGraph
    {
        Guard::check(Guard::uuid($receiptId), 'CORRECTION_SOURCE_ID_INVALID');
        $db = $this->database->connection($connection);
        Guard::check($db->transactionLevel() > 0, 'CORRECTION_SNAPSHOT_REQUIRED');
        $receipt = PaymentReceipt::on($connection)->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($receiptId);
        $components = $receipt->components()->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        // Real M09 proof: source -> components -> sale/snapshot/stock -> cash/debt -> posted command.
        // No marker from a client or Schema::hasTable fallback can replace this call.
        $proof = $this->originalProof->receipt($receipt, 'POSTED');
        $plan = $proof['plan']->toArray();
        $original = ['id' => $receipt->id, 'site_id' => $receipt->site_id, 'kind' => $receipt->kind,
            'sale_id' => $receipt->sale_id, 'sale_kind' => $receipt->sale_kind_context, 'customer_id' => $receipt->customer_id,
            'account_id' => $receipt->account_id, 'shift_id' => $receipt->shift_id, 'period_id' => $receipt->business_period_id,
            'cash_session_id' => $receipt->cash_session_id, 'request_result_id' => $receipt->request_result_id,
            'actor_id' => $receipt->posted_by, 'plan' => $plan, 'components' => $components->sortBy('kind')->values()
                ->map(fn ($component): array => ['id' => $component->id, 'kind' => $component->kind, 'amount' => $component->amount])->all()];
        $rows = fn (string $table): array => $db->table($table)->where('receipt_id', $receiptId)->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()
            ->map(fn ($row): array => $this->normalize((array) $row))->all();
        $roots = $rows('settlement_correction_roots');
        Guard::check(count($roots) <= 1, 'CORRECTION_ROOT_DUPLICATE');
        $corrections = $rows('settlement_corrections');
        $effects = $rows('settlement_correction_account_effects');
        $refunds = $rows('correction_refund_sources');
        $ids = array_column($corrections, 'id');
        $refundIds = array_column($refunds, 'id');
        $effectIds = array_column($effects, 'id');
        $requestIds = [];
        foreach ($corrections as $correction) {
            foreach (['create_request_result_id', 'approve_request_result_id', 'reject_request_result_id'] as $key) {
                if (($correction[$key] ?? null) !== null) {
                    $requestIds[] = $correction[$key];
                }
            }
        }
        $read = fn ($query): array => $query->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get()->map(fn ($row): array => $this->normalize((array) $row))->all();
        $segments = $rows('settlement_correction_segments');
        $accountIds = array_values(array_unique(array_filter([$receipt->account_id,
            ...array_column($effects, 'account_id'), ...array_column($segments, 'account_id')])));

        return new ReceiptGraph($original, $roots[0] ?? null, $corrections, $rows('settlement_correction_postings'), $segments, $effects, $refunds,
            array_map($this->creations->project(...), $read($db->table('refund_obligations')->where(fn ($query) => $query->whereIn('source_id', $ids)->orWhereIn('correction_refund_source_id', $refundIds)))),
            $read($db->table('receivable_entries')->where(fn ($query) => $query->whereIn('settlement_correction_id', $ids)
                ->orWhereIn('settlement_correction_effect_id', $effectIds)->orWhere(fn ($q) => $q->where('source_type', 'SETTLEMENT_CORRECTION')->whereIn('source_id', $ids)))),
            $read($db->table('request_results')->whereIn('id', array_values(array_unique($requestIds)))),
            $read($db->table('customer_site_accounts')->whereIn('id', $accountIds)));
    }

    /**
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>
     */
    private function normalize(array $row): array
    {
        foreach (['before_manifest', 'posting_manifest', 'after_manifest', 'normalized_requested_changes', 'evidence_refs', 'result_payload'] as $key) {
            if (isset($row[$key]) && is_string($row[$key])) {
                $row[$key] = json_decode($row[$key], true, flags: JSON_THROW_ON_ERROR);
            }
        }
        foreach (['version', 'source_version', 'result_source_version', 'revision', 'line_no', 'parent_revision', 'version_before', 'version_after',
            'cash_version_before', 'cash_version_after', 'correction_effect_no', 'origin_revision'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        foreach (['sequence', 'last_sequence', 'sequence_before', 'sequence_after'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (string) $row[$key];
            }
        }
        if (isset($row['cash_projection_applied'])) {
            $row['cash_projection_applied'] = (bool) $row['cash_projection_applied'];
        }

        return $row;
    }
}

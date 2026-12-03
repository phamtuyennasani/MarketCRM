<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Queries;

use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\Sale;
use App\Models\SettlementCorrection;
use App\Models\SettlementCorrectionAccountEffect;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Http\PageParameters;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** One verified report snapshot; no raw manifests, source proofs or command payloads cross this boundary. */
final class SettlementCorrectionQuery
{
    private const array MONEY = ['amount_tendered', 'change', 'retained', 'current_sale', 'debt_collection', 'refund', 'paid', 'credit', 'sale_total'];

    public function __construct(private PaymentRuntime $runtime, private Access $access,
        private ReadSnapshot $snapshots, private EffectiveReceiptState $effective) {}

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds
     * @return array<string,mixed>
     */
    public function listing(User $actor, array $input, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        if (array_diff(array_keys($input), ['site_id', 'receipt_id', 'status', 'kind', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc yêu cầu sửa không được hỗ trợ.']);
        }
        $filters = Validator::make($input, ['site_id' => [$siteIds === null ? 'required' : 'nullable', 'uuid'], 'receipt_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(['PENDING_APPROVAL', 'POSTED', 'REJECTED'])],
            'kind' => ['nullable', Rule::in(['AMOUNT', 'CUSTOMER'])]])->validate();
        $page = PageParameters::fromArray($input + ['per_page' => 25]);
        $siteIds ??= [$filters['site_id']];
        $this->access->authorizeSites($actor, 'payments.view', $siteIds);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            $this->access->authorizeSites($actor, 'payments.view', $siteIds);
            $query = SettlementCorrection::on('mysql_report')->whereIn('site_id', $siteIds)
                ->whereIn('status', ['PENDING_APPROVAL', 'POSTED', 'REJECTED']);
            foreach (['receipt_id', 'status', 'kind'] as $filter) {
                if (isset($filters[$filter])) {
                    $query->where($filter, $filters[$filter]);
                }
            }
            $total = (clone $query)->count();
            $rows = $query->orderByDesc('requested_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get();
            $data = [];
            $states = [];
            foreach ($rows as $row) {
                $states[$row->receipt_id] ??= $this->currentBody($this->effective->read($row->receipt_id));
                $data[] = $this->correction($actor, $row, $states[$row->receipt_id]);
            }

            return ['data' => $data, 'meta' => ['current_page' => $page->page, 'per_page' => $page->perPage,
                'total' => $total, 'last_page' => max(1, intdiv($total, $page->perPage) + ($total % $page->perPage === 0 ? 0 : 1))]];
        });
    }

    /** @return array<string,mixed> */
    public function show(User $actor, string $correctionId): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $correctionId): array {
            $scope = SettlementCorrection::on('mysql_report')->whereKey($correctionId)->firstOrFail(['id', 'site_id']);
            $this->access->authorize($actor, 'payments.view', $scope->site_id);
            $row = SettlementCorrection::on('mysql_report')->whereKey($scope->id)->where('site_id', $scope->site_id)
                ->whereIn('status', ['PENDING_APPROVAL', 'POSTED', 'REJECTED'])->firstOrFail();
            $state = $this->currentBody($this->effective->read($row->receipt_id));

            return [...$this->correction($actor, $row, $state), 'settlement' => $this->receiptResource($actor, $row->receipt_id, $state)];
        });
    }

    /** Also works before a root or correction exists. Reading never materializes a source.
     * @return array<string,mixed>
     */
    public function receipt(User $actor, string $receiptId): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(fn (): array => $this->receiptInSnapshot($actor, $receiptId));
    }

    /** Compose original receipt/sale details without starting a second report snapshot.
     * @return array<string,mixed>
     */
    public function receiptInSnapshot(User $actor, string $receiptId): array
    {
        $this->runtime->assertFull();
        if (DB::connection('mysql_report')->transactionLevel() !== 1) {
            throw new \LogicException('Settlement details require the caller report snapshot.');
        }
        $scope = PaymentReceipt::on('mysql_report')->whereKey($receiptId)->firstOrFail(['id', 'site_id']);
        $this->access->authorize($actor, 'payments.view', $scope->site_id);

        return $this->receiptResource($actor, $scope->id, $this->currentBody($this->effective->read($scope->id)));
    }

    /** A receipt may concern several customers. Never attribute its entire retained amount to its immutable header customer.
     * @return array<string,mixed>
     */
    public function accountHistoryInSnapshot(User $actor, CustomerSiteAccount $account, PageParameters $page): array
    {
        $this->runtime->assertFull();
        if (DB::connection('mysql_report')->transactionLevel() !== 1) {
            throw new \LogicException('Account receipt history requires the caller report snapshot.');
        }
        $this->access->authorize($actor, 'payments.view', $account->site_id);
        $customerRead = $this->access->allows($actor, 'customers.view', $account->site_id);
        $query = PaymentReceipt::on('mysql_report')->where('site_id', $account->site_id)->where('status', 'POSTED')
            ->where(function ($receipts) use ($account): void {
                $receipts->where('customer_id', $account->customer_id)->orWhereExists(function ($segments) use ($account): void {
                    $segments->selectRaw('1')->from('settlement_correction_segments as attribution')
                        ->whereColumn('attribution.receipt_id', 'payment_receipts.id')
                        ->where('attribution.site_id', $account->site_id)->where('attribution.customer_id', $account->customer_id);
                });
            });
        $total = (clone $query)->count();
        $data = [];
        foreach ($query->orderByDesc('posted_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get(['id', 'code', 'kind']) as $receipt) {
            $state = $this->currentBody($this->effective->read($receipt->id));
            $selected = array_values(array_filter($state['segments'], static fn (array $part): bool => $part['customer_id'] === $account->customer_id));
            $collection = BigInteger::zero();
            $refund = BigInteger::zero();
            foreach ($selected as $part) {
                if ($part['kind'] === 'DEBT_COLLECTION') {
                    $collection = $collection->plus($part['amount']);
                } elseif ($part['kind'] === 'REFUND_PAYABLE') {
                    $refund = $refund->plus($part['amount']);
                }
            }
            $data[] = ['receipt_id' => $receipt->id, 'code' => $receipt->code, 'receipt_kind' => $receipt->kind,
                'source_version' => $state['source_version'], 'latest_correction_id' => $state['latest_correction_id'],
                'receipt_effective_retained' => $state['money']['retained'], 'attributed_debt_collection' => (string) $collection,
                'attributed_refund_payable' => (string) $refund, 'attributions' => $this->attributions($selected, $customerRead)];
        }

        return ['data' => $data, 'total' => $total, 'page' => $page->page, 'per_page' => $page->perPage];
    }

    /** @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function receiptResource(User $actor, string $receiptId, array $state): array
    {
        $siteId = $state['site_id'];
        $this->access->authorize($actor, 'payments.view', $siteId);
        $receipt = PaymentReceipt::on('mysql_report')->whereKey($receiptId)->where('site_id', $siteId)->firstOrFail();
        $rows = SettlementCorrection::on('mysql_report')->where('receipt_id', $receiptId)->where('site_id', $siteId)
            ->orderBy('requested_at')->orderBy('id')->get();
        $original = $rows->sortBy('source_version')->first()->before_manifest ?? $state;
        $permissions = $this->permissions($actor, $siteId);
        $attributions = $this->attributions($state['segments'], $permissions['customers_view']);
        $customers = array_values(array_unique(array_filter(array_column($state['segments'], 'customer_id'))));
        $hasAnonymous = in_array(null, array_column($state['segments'], 'customer_id'), true);
        $attribution = count($customers) + ($hasAnonymous ? 1 : 0) > 1 ? 'MULTIPLE' : ($hasAnonymous ? 'ANONYMOUS' : 'CUSTOMER');
        $history = [];
        foreach ($rows as $row) {
            $history[] = $this->correction($actor, $row, $state);
        }
        $result = ['receipt_id' => $receiptId, 'code' => $receipt->code, 'site_id' => $siteId,
            'receipt_kind' => $receipt->kind, 'sale_kind' => $state['sale_kind'], 'source_version' => $state['source_version'],
            'latest_correction_id' => $state['latest_correction_id'], 'original_shift_id' => $state['original_shift_id'],
            'origin_period_id' => $state['origin_period_id'], 'original' => $this->money($original['money']),
            'effective' => $this->money($state['money']), 'attribution' => $attribution, 'attributions' => $attributions,
            'refund_sources' => $this->refunds($state['refunds'], $permissions['customers_view']),
            'refund_obligations' => $this->obligations($state['obligations'], $permissions['customers_view']),
            'history' => $history, 'permissions' => $permissions];
        if ($permissions['customers_view']) {
            $result['original_customer_id'] = $state['original_customer_id'];
            $result['effective_customer_id'] = $attribution === 'CUSTOMER' && count($customers) === 1 ? $customers[0] : null;
        }
        if ($permissions['sales_view']) {
            $result['sale_id'] = $state['sale_id'];
            $result['source_sale'] = $state['sale_id'] === null ? null : Sale::on('mysql_report')->whereKey($state['sale_id'])
                ->where('site_id', $siteId)->first(['id', 'code'])?->only(['id', 'code']);
        }

        return $result;
    }

    /** @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function correction(User $actor, SettlementCorrection $row, array $state): array
    {
        $permissions = $this->permissions($actor, $row->site_id);
        $input = $row->normalized_requested_changes;
        $proposed = array_intersect_key($input, array_flip(['amount_tendered', 'actual_historical_change', 'correction_amount']));
        if ($permissions['customers_view']) {
            $proposed += array_intersect_key($input, array_flip(['correct_customer_id', 'selected_segment_id', 'recipient_reference']));
        }
        $effects = [];
        foreach (SettlementCorrectionAccountEffect::on('mysql_report')->where('correction_id', $row->id)->where('site_id', $row->site_id)->orderBy('line_no')->get() as $effect) {
            $part = $effect->only(['id', 'kind', 'signed_amount', 'balance_before', 'balance_after']);
            if ($permissions['customers_view']) {
                $part += $effect->only(['customer_id', 'account_id']);
            }
            $effects[] = $part;
        }
        $result = ['id' => $row->id, 'document_id' => $row->id, 'type' => 'SETTLEMENT_CORRECTION', 'code' => $row->code,
            'receipt_id' => $row->receipt_id, 'site_id' => $row->site_id, 'kind' => $row->kind, 'receipt_kind' => $row->receipt_kind,
            'status' => $row->status, 'version' => $row->version, 'source_version' => $row->source_version,
            'result_source_version' => $row->result_source_version, 'previous_correction_id' => $row->previous_correction_id,
            'original_shift_id' => $row->original_shift_id, 'origin_period_id' => $row->origin_period_id,
            'expected_shift_id' => $row->expected_shift_id, 'posting_shift_id' => $row->posting_shift_id, 'posting_period_id' => $row->posting_period_id,
            'requested_by' => $row->requested_by, 'requested_at' => $row->requested_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'approved_by' => $row->approved_by, 'approved_at' => $row->approved_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'rejected_by' => $row->rejected_by, 'rejected_at' => $row->rejected_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'reason' => $row->request_reason, 'rejection_reason' => $row->rejection_reason, 'evidence_count' => count($row->evidence_refs),
            'proposed' => $proposed, 'before' => $this->money($row->before_manifest['money']),
            'after' => $row->after_manifest === null ? null : $this->money($row->after_manifest['money']),
            'account_effects' => $effects, 'cash_projection' => ['applied' => $row->cash_projection_applied, 'delta' => $row->cash_delta],
            'is_stale' => $row->status === 'PENDING_APPROVAL' && $row->source_version !== $state['source_version'],
            'permissions' => $permissions];
        if ($permissions['cash_view']) {
            $result['cash_projection'] += ['original_cash_session_id' => $row->original_cash_session_id,
                'posting_cash_session_id' => $row->posting_cash_session_id, 'projection_before' => $row->projection_before,
                'projection_after' => $row->projection_after];
        }
        if ($permissions['sales_view']) {
            $result['sale_id'] = $row->sale_id;
        }

        return $result;
    }

    /** @param array<string,mixed> $money
     * @return array<string,mixed>
     */
    private function money(array $money): array
    {
        return array_intersect_key($money, array_flip(self::MONEY));
    }

    /** @return array<string,bool> */
    private function permissions(User $actor, string $siteId): array
    {
        return ['customers_view' => $this->access->allows($actor, 'customers.view', $siteId),
            'sales_view' => $this->access->allows($actor, 'sales.view', $siteId),
            'cash_view' => $this->access->allows($actor, 'cash.view', $siteId),
            'correct' => $this->access->allows($actor, 'payments.correct', $siteId),
            'refund_approve' => $this->access->allows($actor, 'refund.approve', $siteId)];
    }

    /** @param list<array<string,mixed>> $segments
     * @return list<array<string,mixed>>
     */
    private function attributions(array $segments, bool $customerRead): array
    {
        $profiles = $customerRead ? Customer::on('mysql_report')->whereIn('id', array_filter(array_column($segments, 'customer_id')))
            ->get(['id', 'code', 'name', 'is_active'])->keyBy('id') : collect();
        $result = [];
        foreach ($segments as $segment) {
            $row = array_intersect_key($segment, array_flip(['id', 'kind', 'amount', 'line_no', 'revision', 'status']));
            $row['selectable'] = $segment['kind'] === 'DEBT_COLLECTION' && $segment['amount'] !== '0';
            if ($customerRead) {
                $row += array_intersect_key($segment, array_flip(['customer_id', 'account_id', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference']));
                $row['customer'] = $profiles->get($segment['customer_id'])?->only(['id', 'code', 'name', 'is_active']);
            }
            $result[] = $row;
        }

        return $result;
    }

    /** @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function refunds(array $rows, bool $customerRead): array
    {
        return array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
            'id', 'correction_id', 'segment_id', 'segment_kind', 'amount',
            ...($customerRead ? ['customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key'] : []),
        ])), $rows);
    }

    /** @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function obligations(array $rows, bool $customerRead): array
    {
        return array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
            'id', 'correction_refund_source_id', 'approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount', 'version', 'status',
            ...($customerRead ? ['customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key'] : []),
        ])), $rows);
    }

    /** A resource-only sidecar. Historical correction bodies and fingerprints remain creation facts.
     * @return array<string,mixed>
     */
    private function currentBody(EffectiveReceiptSnapshot $snapshot): array
    {
        return [...$snapshot->body, 'obligations' => $snapshot->currentObligations];
    }
}

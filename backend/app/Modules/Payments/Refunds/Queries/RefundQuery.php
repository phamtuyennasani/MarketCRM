<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Queries;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Refunds\Services\RefundQuantityPresentation;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Current money is composed from the proven live progression inside one report snapshot. */
final class RefundQuery
{
    public function __construct(private Access $access,
        private ReadSnapshot $snapshots, private ReturnFinancialState $returns, private RefundObligationState $refunds,
        private RefundQuantityPresentation $quantities) {}

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds
     * @return array<string,mixed>
     */
    public function resolutions(User $actor, array $input, ?array $siteIds = null): array
    {
        $filters = $this->filters($input, [
            'source_kind' => ['nullable', Rule::in(['RETURN', 'VOID'])],
            'status' => ['nullable', Rule::in(['PENDING_REVIEW', 'APPROVED_PENDING_PAYOUT', 'SETTLED'])],
            'settlement_policy' => ['nullable', Rule::in(['LEGACY_MANUAL_SPLIT', 'DEBT_FIRST'])],
            'customer_id' => ['nullable', 'uuid'],
            'sale_id' => ['nullable', 'uuid'],
            'from_at' => ['nullable', 'date'],
            'to_at' => ['nullable', 'date'],
        ], $siteIds === null);
        $page = PageParameters::fromArray($input);
        $siteIds ??= [$filters['site_id']];
        $this->access->authorizeSites($actor, 'payments.view', $siteIds);
        if (isset($filters['customer_id'])) {
            $this->access->authorizeSites($actor, 'customers.view', $siteIds);
        }
        if (isset($filters['sale_id'])) {
            $this->access->authorizeSites($actor, 'sales.view', $siteIds);
        }

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            $this->access->authorizeSites($actor, 'payments.view', $siteIds);
            $query = ReturnFinancialResolution::on('mysql_report')->whereIn('site_id', $siteIds)
                ->whereIn('status', ['PENDING_REVIEW', 'APPROVED_PENDING_PAYOUT', 'SETTLED']);
            foreach (['source_kind', 'status', 'settlement_policy', 'customer_id', 'sale_id'] as $field) {
                if (isset($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            if (isset($filters['from_at'])) {
                $query->where('created_at', '>=', CarbonImmutable::parse($filters['from_at'])->utc()->format('Y-m-d H:i:s.u'));
            }
            if (isset($filters['to_at'])) {
                $query->where('created_at', '<=', CarbonImmutable::parse($filters['to_at'])->utc()->format('Y-m-d H:i:s.u'));
            }
            $total = (clone $query)->count();
            $data = [];
            foreach ($query->orderByDesc('created_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get(['id']) as $row) {
                $data[] = $this->resolutionInSnapshot($actor, $row->id);
            }

            return $this->page($data, $total, $page);
        });
    }

    /** @return array<string,mixed> */
    public function resolution(User $actor, string $id): array
    {

        return $this->snapshots->run(fn (): array => $this->resolutionInSnapshot($actor, $id));
    }

    /** An explicit legacy registration context, never an implicit write/backfill.
     * @return array<string,mixed>
     */
    public function registration(User $actor, string $kind, string $id): array
    {
        abort_unless(in_array($kind, ['RETURN', 'VOID'], true), 404);

        return $this->snapshots->run(function () use ($actor, $kind, $id): array {
            $source = $kind === 'RETURN' ? SaleReturn::on('mysql_report')->whereKey($id)->firstOrFail(['id', 'site_id'])
                : SaleCorrection::on('mysql_report')->whereKey($id)->where('type', 'VOID')->firstOrFail(['id', 'site_id']);
            $this->access->authorize($actor, 'payments.view', $source->site_id);
            $this->access->authorize($actor, 'sales.view', $source->site_id);
            $existing = ReturnFinancialResolution::on('mysql_report')->where('site_id', $source->site_id)
                ->where('source_kind', $kind)->where('source_id', $source->id)->first(['id', 'source_version', 'source_fingerprint', 'return_value']);
            $facts = $existing === null ? $this->returns->registration($kind, $source->id)->body : $existing->only(['source_version', 'source_fingerprint', 'return_value']);

            return ['source_kind' => $kind, 'source_id' => $source->id, 'site_id' => $source->site_id,
                'source_version' => $facts['source_version'], 'source_fingerprint' => $facts['source_fingerprint'],
                'return_value' => $facts['return_value'], 'resolution_id' => $existing?->id,
                'permissions' => $this->permissions($actor, $source->site_id)];
        });
    }

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds
     * @return array<string,mixed>
     */
    public function obligations(User $actor, array $input, ?array $siteIds = null): array
    {
        $filters = $this->filters($input, ['source_type' => ['nullable', Rule::in(['CORRECTION', 'RETURN'])],
            'status' => ['nullable', Rule::in(['APPROVED_PENDING_PAYOUT', 'PARTIALLY_PAID', 'SETTLED'])]], $siteIds === null);
        $page = PageParameters::fromArray($input);
        $siteIds ??= [$filters['site_id']];
        $this->access->authorizeSites($actor, 'payments.view', $siteIds);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            $this->access->authorizeSites($actor, 'payments.view', $siteIds);
            $query = RefundObligation::on('mysql_report')->whereIn('site_id', $siteIds);
            foreach (['source_type', 'status'] as $field) {
                if (isset($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            $total = (clone $query)->count();
            $data = [];
            foreach ($query->orderByDesc('approved_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get(['id']) as $row) {
                $data[] = $this->obligationInSnapshot($actor, $row->id);
            }

            return $this->page($data, $total, $page);
        });
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function obligation(User $actor, string $id, array $input = []): array
    {
        if (array_diff(array_keys($input), ['page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc lịch sử chi không được hỗ trợ.']);
        }
        $page = PageParameters::fromArray($input);

        return $this->snapshots->run(fn (): array => $this->obligationInSnapshot($actor, $id, $page));
    }

    /** @return array<string,mixed> */
    public function intent(User $actor, string $obligationId, string $intentId): array
    {

        return $this->snapshots->run(function () use ($actor, $obligationId, $intentId): array {
            $scope = RefundPayoutIntent::on('mysql_report')->whereKey($intentId)->where('obligation_id', $obligationId)->firstOrFail(['id', 'site_id']);
            $this->access->authorize($actor, 'payments.view', $scope->site_id);
            $snapshot = $this->refunds->read($obligationId);
            $permissions = $this->permissions($actor, $scope->site_id);
            foreach ($snapshot->intents as $intent) {
                if ($intent['id'] === $scope->id) {
                    $payout = null;
                    foreach ($snapshot->payouts as $posted) {
                        if ($posted['id'] === $intent['payout_id']) {
                            $payout = $this->payoutResource($posted, $permissions);
                        }
                    }

                    return [...$this->intentResource($actor, $intent, $permissions),
                        'payout' => $payout,
                        'obligation' => $this->obligationResource($actor, $snapshot, PageParameters::fromArray([]))];
                }
            }
            abort(404);
        });
    }

    /** CRM may enter from the persistent intent ID saved before handover.
     * @return array<string,mixed>
     */
    public function intentForCrm(User $actor, string $intentId): array
    {
        $scope = RefundPayoutIntent::on('mysql_report')->whereKey($intentId)->firstOrFail(['id', 'site_id', 'obligation_id']);
        $this->access->authorize($actor, 'payments.view', $scope->site_id);

        return $this->intent($actor, $scope->obligation_id, $scope->id);
    }

    /** Compose only inside the caller's report RR; no historical/creation-only proof path.
     * @return array<string,mixed>
     */
    public function obligationInSnapshot(User $actor, string $id, ?PageParameters $page = null): array
    {
        if (DB::connection('mysql_report')->transactionLevel() !== 1) {
            throw new \LogicException('Refund details require the caller report snapshot.');
        }
        $scope = RefundObligation::on('mysql_report')->whereKey($id)->firstOrFail(['id', 'site_id']);
        $this->access->authorize($actor, 'payments.view', $scope->site_id);
        $snapshot = $this->refunds->read($scope->id);

        return $this->obligationResource($actor, $snapshot, $page ?? PageParameters::fromArray([]));
    }

    /** @return array<string,mixed> */
    private function obligationResource(User $actor, RefundObligationSnapshot $snapshot, PageParameters $page): array
    {
        $permissions = $this->permissions($actor, $snapshot->current['site_id']);
        $result = $this->pick($snapshot->current, ['id', 'site_id', 'approved_amount', 'paid_amount', 'remaining_amount',
            'reserved_amount', 'available_amount', 'status', 'version', 'pending_count']);
        $result['source'] = $this->pick($snapshot->creation, ['source_type', 'source_id', 'settlement_correction_id',
            'return_financial_resolution_id', 'approved_by', 'approved_at']);
        $result['recipient'] = $this->recipient($snapshot->creation, $permissions['customers_view']);
        $result['permissions'] = $permissions;
        $result['intents'] = [];
        $intents = $this->history($snapshot->intents, $page, 'created_at');
        foreach ($intents['data'] as $intent) {
            $result['intents'][] = $this->intentResource($actor, $intent, $permissions);
        }
        $result['intents_meta'] = $intents['meta'];
        $result['payouts'] = [];
        $payouts = $this->history($snapshot->payouts, $page, 'posted_at');
        foreach ($payouts['data'] as $payout) {
            $result['payouts'][] = $this->payoutResource($payout, $permissions);
        }
        $result['payouts_meta'] = $payouts['meta'];
        if ($permissions['sales_view']) {
            $result['source'] += $this->pick($snapshot->creation, ['sale_id']);
        }

        return $result;
    }

    /** @param array<string,mixed> $intent
     * @param  array<string,bool>  $permissions
     * @return array<string,mixed>
     */
    private function intentResource(User $actor, array $intent, array $permissions): array
    {
        $part = $this->pick($intent, ['id', 'code', 'obligation_id', 'site_id', 'amount', 'status', 'version', 'cashier_id',
            'created_by', 'finalized_by', 'cancelled_by', 'created_at', 'finalized_at', 'confirmed_not_delivered', 'finalization_reason', 'payout_id']);
        $part['recipient'] = $this->recipient($intent, $permissions['customers_view']);
        if ($permissions['customers_view']) {
            $part['delivery_reference'] = $intent['delivery_reference'];
        }
        if ($permissions['cash_view']) {
            $part += $this->pick($intent, ['cash_session_id', 'shift_id', 'business_period_id']);
        }
        $pending = $intent['status'] === 'PENDING_CONFIRMATION';
        $owner = $intent['cashier_id'] === $actor->id;
        $part['permissions'] = ['confirm' => $pending && $owner && $permissions['pay'],
            'cancel' => $pending && (($owner && $permissions['pay']) || $permissions['approve'])];

        return $part;
    }

    /** @param array<string,mixed> $payout
     * @param  array<string,bool>  $permissions
     * @return array<string,mixed>
     */
    private function payoutResource(array $payout, array $permissions): array
    {
        $part = $this->pick($payout, ['id', 'code', 'obligation_id', 'payout_intent_id', 'site_id', 'amount', 'intent_amount',
            'status', 'method', 'cashier_id', 'remainder_not_delivered', 'remainder_reason', 'paid_at', 'posted_at']);
        $part['recipient'] = $this->recipient($payout, $permissions['customers_view']);
        if ($permissions['customers_view']) {
            $part['delivery_reference'] = $payout['delivery_reference'];
        }
        if ($permissions['cash_view']) {
            $part += $this->pick($payout, ['cash_session_id', 'cash_event_id', 'shift_id', 'business_period_id']);
        }

        return $part;
    }

    /** @return array<string,mixed> */
    public function resolutionInSnapshot(User $actor, string $id): array
    {
        if (DB::connection('mysql_report')->transactionLevel() !== 1) {
            throw new \LogicException('Return financial details require the caller report snapshot.');
        }
        $scope = ReturnFinancialResolution::on('mysql_report')->whereKey($id)->firstOrFail(['id', 'site_id']);
        $this->access->authorize($actor, 'payments.view', $scope->site_id);
        $snapshot = $this->returns->read($scope->id);
        $body = $snapshot->body;
        $row = $body['resolution'];
        $permissions = $this->permissions($actor, $scope->site_id);
        $result = $this->pick($row, ['id', 'code', 'site_id', 'source_kind', 'basis_kind', 'settlement_policy', 'status', 'version',
            'source_version', 'return_value', 'created_by', 'approved_by', 'created_at', 'approved_at', 'posted_at',
            'confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount',
            'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount', 'debt_entry_id',
            'effective_sale_total', 'effective_paid_amount', 'effective_credit_amount', 'prior_refund_amount', 'prior_debt_cancel_amount',
            'reason', 'evidence_note', 'legacy_evidence_note', 'refund_obligation_id']);
        $actorIds = array_values(array_unique(array_filter([$row['created_by'], $row['approved_by']])));
        $actors = $actorIds === [] ? collect() : User::on('mysql_report')->whereIn('id', $actorIds)->get(['id', 'name', 'username'])->keyBy('id');
        $result['creator'] = $row['created_by'] !== null && $actors->has($row['created_by'])
            ? $actors->get($row['created_by'])?->only(['id', 'name', 'username']) : null;
        $result['approver'] = $row['approved_by'] !== null && $actors->has($row['approved_by'])
            ? $actors->get($row['approved_by'])?->only(['id', 'name', 'username']) : null;
        $result['permissions'] = $permissions;
        $result['obligation'] = $row['refund_obligation_id'] === null ? null : $this->obligationInSnapshot($actor, $row['refund_obligation_id']);
        $result['effective_financial_status'] = $result['obligation']['status'] ?? $row['status'];
        $result['paid_amount'] = $result['obligation']['paid_amount'] ?? '0';
        $result['remaining_refund_amount'] = $result['obligation']['remaining_amount'] ?? '0';
        $result['current_account'] = null;
        if ($permissions['customers_view']) {
            $result += $this->pick($row, ['customer_id', 'account_id', 'opening_receivable_id', 'recipient_reference', 'account_balance_before', 'account_balance_after']);
            $result['debt_before'] = ($row['settlement_policy'] ?? 'LEGACY_MANUAL_SPLIT') === 'DEBT_FIRST'
                ? ($row['account_balance_before'] ?? '0')
                : $row['account_balance_before'];
            $result['debt_after'] = ($row['settlement_policy'] ?? 'LEGACY_MANUAL_SPLIT') === 'DEBT_FIRST'
                ? ($row['account_balance_after'] ?? '0')
                : $row['account_balance_after'];
            $result['customer'] = $row['customer_id'] === null ? null : Customer::on('mysql_report')->whereKey($row['customer_id'])
                ->first(['id', 'code', 'name'])?->only(['id', 'code', 'name']);
            if ($body['account'] !== null) {
                $result['current_account'] = $this->pick($body['account'], ['id', 'customer_id', 'balance', 'version', 'last_sequence']);
            }
            $result['evidence_receipts'] = [];
            $captured = $row['approval_manifest']['evidence']['receipts'] ?? [];
            $codes = PaymentReceipt::on('mysql_report')->where('site_id', $scope->site_id)
                ->whereIn('id', array_column($captured, 'receipt_id'))->pluck('code', 'id');
            foreach ($captured as $receipt) {
                $result['evidence_receipts'][] = ['receipt_id' => $receipt['receipt_id'], 'code' => $codes->get($receipt['receipt_id']),
                    'receipt_kind' => $receipt['receipt_kind'], 'source_version' => $receipt['source_version']];
            }
        }
        if ($permissions['sales_view']) {
            $result['sale_id'] = $row['sale_id'];
            $result['source_id'] = $row['source_id'];
            $result['sale_code'] = Sale::on('mysql_report')->whereKey($row['sale_id'])->value('code');
            $result['source_code'] = $row['source_kind'] === 'RETURN'
                ? SaleReturn::on('mysql_report')->whereKey($row['source_id'])->value('code')
                : SaleCorrection::on('mysql_report')->whereKey($row['source_id'])->value('code');
            $result['quantities'] = $this->quantities->read($snapshot);
            if ($row['source_kind'] === 'RETURN') {
                $result['return_lines'] = SaleReturnLine::on('mysql_report')
                    ->where('sale_return_id', $row['source_id'])
                    ->with(['product:id,code,name', 'lot:id,lot_code'])
                    ->orderBy('line_no')
                    ->get()
                    ->map(static fn (SaleReturnLine $line): array => [
                        'id' => $line->id,
                        'line_no' => $line->line_no,
                        'sale_item_id' => $line->sale_item_id,
                        'product_id' => $line->product_id,
                        'product_code' => $line->product->code,
                        'product_name' => $line->product->name,
                        'lot_id' => $line->lot_id,
                        'lot_code' => $line->lot->lot_code,
                        'qty' => $line->qty,
                        'disposition' => $line->disposition,
                        'condition' => $line->condition,
                        'allocated_return_amount' => $line->allocated_return_amount,
                        'effective_return_amount' => $line->effective_return_amount,
                    ])->all();
            }
        }
        if ($permissions['cash_view']) {
            $result += $this->pick($row, ['posting_cash_session_id', 'posting_shift_id', 'posting_period_id']);
        }
        $result['approval_context'] = $this->pick($body['payment_basis'], ['mode', 'effective_source_version',
            'effective_paid_amount', 'effective_credit_amount', 'old_debt_collection_amount']);
        $result['approval_context'] += $this->pick($body['sale'], ['value', 'received_value', 'prior_refund_amount', 'prior_debt_cancel_amount']);

        return $result;
    }

    /** @param array<string,mixed> $input
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>
     */
    private function filters(array $input, array $extra, bool $siteRequired): array
    {
        if (array_diff(array_keys($input), ['site_id', 'page', 'per_page', ...array_keys($extra)]) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc hoàn tiền không được hỗ trợ.']);
        }

        return Validator::make($input, ['site_id' => [$siteRequired ? 'required' : 'nullable', 'uuid'], ...$extra])->validate();
    }

    /** @return array<string,bool> */
    private function permissions(User $actor, string $siteId): array
    {
        return ['approve' => $this->access->allows($actor, 'refund.approve', $siteId),
            'pay' => $this->access->allows($actor, 'refund.pay', $siteId),
            'customers_view' => $this->access->allows($actor, 'customers.view', $siteId),
            'sales_view' => $this->access->allows($actor, 'sales.view', $siteId),
            'cash_view' => $this->access->allows($actor, 'cash.view', $siteId)];
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function recipient(array $row, bool $canRead): array
    {
        $result = $this->pick($row, ['beneficiary_kind']);
        if ($canRead) {
            if ($row['beneficiary_kind'] === 'CUSTOMER') {
                // Intent/payout schemas store the proven customer identity in the typed beneficiary key.
                $customerId = $row['customer_id'] ?? $row['beneficiary_key'];
                $result['customer_id'] = $customerId;
                $result['customer'] = Customer::on('mysql_report')->whereKey($customerId)->first(['id', 'code', 'name'])?->only(['id', 'code', 'name']);
            } else {
                $result += $this->pick($row, ['recipient_reference']);
            }
        }

        return $result;
    }

    /** @param array<string,mixed> $row
     * @param  list<string>  $keys
     * @return array<string,mixed>
     */
    private function pick(array $row, array $keys): array
    {
        $result = array_intersect_key($row, array_flip($keys));
        foreach ($result as $key => $value) {
            if (str_ends_with($key, '_at') && $value !== null) {
                $result[$key] = ($value instanceof DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse($value, 'UTC'))
                    ->utc()->format('Y-m-d\TH:i:s.u\Z');
            }
        }

        return $result;
    }

    /** @param list<array<string,mixed>> $data
     * @return array<string,mixed>
     */
    private function page(array $data, int $total, PageParameters $page): array
    {
        return ['data' => $data, 'meta' => ['current_page' => $page->page, 'per_page' => $page->perPage,
            'total' => $total, 'last_page' => max(1, intdiv($total, $page->perPage) + ($total % $page->perPage === 0 ? 0 : 1))]];
    }

    /** @param list<array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private function history(array $rows, PageParameters $page, string $time): array
    {
        usort($rows, static fn (array $left, array $right): int => strcmp($right[$time] ?? '', $left[$time] ?? '') ?: strcmp($right['id'], $left['id']));
        $total = count($rows);
        $offset = $page->page - 1 > intdiv($total, $page->perPage) ? $total : ($page->page - 1) * $page->perPage;

        return $this->page(array_slice($rows, $offset, $page->perPage), $total, $page);
    }
}

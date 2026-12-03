<?php

declare(strict_types=1);

namespace App\Modules\Payments\Queries;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\ReceiptComponent;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Errors\DomainError;
use App\Support\Http\PageParameters;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class PaymentReceiptQuery
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots, private SettlementCorrectionQuery $corrections) {}

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds
     * @return array{data:list<array<string,mixed>>,meta:array{current_page:int,per_page:int,total:int,last_page:int}}
     */
    public function listing(User $actor, array $input, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        if (array_diff(array_keys($input), ['site_id', 'kind', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc phiếu thu không được hỗ trợ.']);
        }
        $filters = Validator::make($input, ['site_id' => [$siteIds === null ? 'required' : 'nullable', 'uuid'],
            'kind' => ['nullable', Rule::in(['CHECKOUT', 'DEBT_COLLECTION'])]])->validate();
        $page = PageParameters::fromArray($input + ['per_page' => 50]);
        $siteIds ??= [$filters['site_id']];
        $this->access->authorizeSites($actor, 'payments.view', $siteIds);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            // Current ACL is deliberately read outside the retained report facts.
            $this->access->authorizeSites($actor, 'payments.view', $siteIds);
            $query = PaymentReceipt::on('mysql_report')->whereIn('site_id', $siteIds)->where('status', 'POSTED');
            if (isset($filters['kind'])) {
                $query->where('kind', $filters['kind']);
            }
            $total = (clone $query)->count();
            $receipts = $query->orderByDesc('posted_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get();

            $resources = [];
            foreach ($receipts->groupBy('site_id') as $siteId => $siteReceipts) {
                foreach ($this->resources($actor, $siteReceipts, $siteId) as $entry) {
                    $resources[$entry['id']] = $entry;
                }
            }

            return ['data' => array_values($receipts->map(fn (PaymentReceipt $receipt): array => $resources[$receipt->id])->all()),
                'meta' => ['current_page' => $page->page, 'per_page' => $page->perPage, 'total' => $total,
                    'last_page' => max(1, intdiv($total, $page->perPage) + ($total % $page->perPage === 0 ? 0 : 1))]];
        });
    }

    /** @return array<string,mixed> */
    public function show(User $actor, string $receiptId): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(function () use ($actor, $receiptId): array {
            // Resolve only the immutable scope before permission checks; do not
            // fetch a receipt amount, customer profile or cash projection yet.
            $scope = PaymentReceipt::on('mysql_report')->whereKey($receiptId)->firstOrFail(['id', 'site_id']);
            $this->access->authorize($actor, 'payments.view', $scope->site_id);
            $receipt = PaymentReceipt::on('mysql_report')->whereKey($scope->id)->where('site_id', $scope->site_id)
                ->where('status', 'POSTED')->firstOrFail();

            return [...$this->resources($actor, new Collection([$receipt]), $scope->site_id)[0],
                'settlement' => $this->corrections->receiptInSnapshot($actor, $scope->id)];
        });
    }

    /** Caller has authorized this exact site before reading any financial row.
     * @param  Collection<int,PaymentReceipt>  $receipts
     * @return list<array<string,mixed>>
     */
    private function resources(User $actor, Collection $receipts, string $siteId): array
    {
        if ($receipts->isEmpty()) {
            return [];
        }
        $customerAccess = $this->access->allows($actor, 'customers.view', $siteId);
        $saleAccess = $this->access->allows($actor, 'sales.view', $siteId);
        $components = ReceiptComponent::on('mysql_report')->whereIn('receipt_id', $receipts->modelKeys())
            ->orderBy('kind')->get()->groupBy('receipt_id');
        $snapshots = SaleSettlementSnapshot::on('mysql_report')->where('site_id', $siteId)->where('status', 'POSTED')
            ->whereIn('receipt_id', $receipts->modelKeys())->get()->keyBy('receipt_id');
        $customers = $customerAccess ? Customer::on('mysql_report')->whereIn('id', $receipts->pluck('customer_id')->filter())
            ->get(['id', 'code', 'name', 'type'])->keyBy('id') : new Collection;
        $sales = $saleAccess ? Sale::on('mysql_report')->where('site_id', $siteId)->whereIn('id', $receipts->pluck('sale_id')->filter())
            ->get(['id', 'code'])->keyBy('id') : new Collection;
        $result = [];
        foreach ($receipts as $receipt) {
            $snapshot = $snapshots->get($receipt->id);
            if ($receipt->kind === 'CHECKOUT' && $snapshot === null) {
                throw new DomainError('PAYMENT_RECEIPT_INCONSISTENT', 'Phiếu thu chưa có bản chụp thanh toán hoàn chỉnh.', 409);
            }
            $parts = [];
            $collection = '0';
            foreach ($components->get($receipt->id, collect()) as $component) {
                $parts[] = ['kind' => $component->kind, 'amount' => $component->amount];
                if ($component->kind === 'DEBT_COLLECTION') {
                    $collection = $component->amount;
                }
            }
            $paymentStatus = $snapshot === null ? null : ($snapshot->paid_at_checkout === $snapshot->total_at_checkout
                ? 'PAID' : ($snapshot->paid_at_checkout === '0' ? 'UNPAID' : 'PARTIALLY_PAID'));
            $row = [
                'id' => $receipt->id, 'document_id' => $receipt->id, 'type' => 'PAYMENT_RECEIPT', 'receipt_id' => $receipt->id,
                'code' => $receipt->code, 'kind' => $receipt->kind, 'receipt_kind' => $receipt->kind, 'method' => $receipt->method,
                'status' => $receipt->status, 'version' => $receipt->version, 'site_id' => $receipt->site_id,
                'shift_id' => $receipt->shift_id, 'business_period_id' => $receipt->business_period_id,
                'cash_session_id' => $receipt->cash_session_id, 'sale_kind' => $snapshot?->sale_kind,
                'amount_tendered' => $receipt->amount_tendered, 'change_amount' => $receipt->change_amount,
                'retained_amount' => $receipt->retained_amount, 'components' => $parts,
                'total_sale' => $snapshot?->total_at_checkout, 'paid_at_checkout' => $snapshot->paid_at_checkout ?? '0',
                'debt_added_at_checkout' => $snapshot->debt_added_at_checkout ?? '0',
                'debt_collection_amount' => $snapshot->debt_collection_amount ?? $collection,
                'payment_status_at_checkout' => $paymentStatus, 'payment_status' => $paymentStatus,
                'debt_before' => $receipt->debt_before, 'debt_after' => $receipt->debt_after,
                'account_id' => $receipt->account_id, 'account_version_before' => $receipt->account_version_before,
                'account_version_after' => $receipt->account_version_after, 'snapshot_id' => $snapshot?->id,
                'cash_event_id' => $receipt->cash_event_id, 'credit_entry_id' => $snapshot?->credit_entry_id,
                'debt_entry_id' => $receipt->debt_entry_id, 'posted_by' => $receipt->posted_by,
                'received_at' => $receipt->received_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'posted_at' => $receipt->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'notes' => $receipt->notes,
                'permissions' => ['customers_view' => $customerAccess, 'sales_view' => $saleAccess],
            ];
            if ($customerAccess) {
                $row['customer_id'] = $receipt->customer_id;
                $row['customer'] = $customers->get($receipt->customer_id)?->only(['id', 'code', 'name', 'type']);
            }
            if ($saleAccess) {
                $row['sale_id'] = $receipt->sale_id;
                $row['source_sale'] = $sales->get($receipt->sale_id)?->only(['id', 'code']);
            }
            $result[] = $row;
        }

        return $result;
    }
}

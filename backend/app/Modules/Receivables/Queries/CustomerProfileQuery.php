<?php

declare(strict_types=1);

namespace App\Modules\Receivables\Queries;

use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableEntry;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleSettlementSnapshot;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Decimal\Money;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Cross-site wholesale customer profile for CRM: totals, per-site breakdown, and enriched debt history. */
final class CustomerProfileQuery
{
    public function __construct(private Access $access, private ReadSnapshot $snapshots, private ReceivableLedgerEnricher $enricher) {}

    /** @param array<string, mixed> $input
     * @param  list<string>|null  $siteIds
     * @return array<string, mixed>
     */
    public function show(User $actor, string $customerId, array $input = [], ?array $siteIds = null): array
    {
        if (array_diff(array_keys($input), ['site_id', 'from_at', 'to_at', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc hồ sơ khách hàng không được hỗ trợ.']);
        }
        $filters = Validator::make(['customer_id' => $customerId, ...$input], [
            'customer_id' => ['required', 'uuid'],
            'site_id' => ['nullable', 'uuid'],
            'from_at' => ['nullable', 'date'],
            'to_at' => ['nullable', 'date'],
        ])->validate();
        $page = PageParameters::fromArray($input);

        if (isset($filters['site_id'])) {
            $targetSites = [$filters['site_id']];
        } elseif ($siteIds !== null) {
            $targetSites = $siteIds;
        } else {
            $targetSites = array_values(array_map(
                static fn (mixed $id): string => (string) $id,
                $this->access->siteAccess($actor, activeOnly: false)->sitesWith(['customers.view', 'payments.view'])->modelKeys(),
            ));
        }

        $this->access->authorizeSites($actor, 'customers.view', $targetSites);
        $this->access->authorizeSites($actor, 'payments.view', $targetSites);

        $fromUtc = isset($filters['from_at']) ? CarbonImmutable::parse($filters['from_at'])->utc()->format('Y-m-d H:i:s.u') : null;
        $toUtc = isset($filters['to_at']) ? CarbonImmutable::parse($filters['to_at'])->utc()->format('Y-m-d H:i:s.u') : null;

        return $this->snapshots->run(function () use ($actor, $customerId, $targetSites, $fromUtc, $toUtc, $page): array {
            $this->access->authorizeSites($actor, 'customers.view', $targetSites);
            $this->access->authorizeSites($actor, 'payments.view', $targetSites);

            $customer = Customer::on('mysql_report')->findOrFail($customerId);
            $sites = Site::on('mysql_report')->whereIn('id', $targetSites)->orderBy('code')->get(['id', 'code', 'name']);
            $accounts = CustomerSiteAccount::on('mysql_report')
                ->where('customer_id', $customer->id)
                ->whereIn('site_id', $targetSites)
                ->get()
                ->keyBy('site_id');

            $salesQuery = Sale::on('mysql_report')
                ->where('customer_id', $customer->id)
                ->whereIn('site_id', $targetSites)
                ->where('status', 'POSTED');
            if ($fromUtc !== null) {
                $salesQuery->where('posted_at', '>=', $fromUtc);
            }
            if ($toUtc !== null) {
                $salesQuery->where('posted_at', '<=', $toUtc);
            }
            $sales = $salesQuery->get(['id', 'site_id', 'total_amount']);

            $returnsQuery = SaleReturn::on('mysql_report')
                ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
                ->where('sales.customer_id', $customer->id)
                ->whereIn('sale_returns.site_id', $targetSites)
                ->where('sale_returns.status', 'POSTED');
            if ($fromUtc !== null) {
                $returnsQuery->where('sale_returns.posted_at', '>=', $fromUtc);
            }
            if ($toUtc !== null) {
                $returnsQuery->where('sale_returns.posted_at', '<=', $toUtc);
            }
            $returns = $returnsQuery->get(['sale_returns.id', 'sale_returns.site_id', 'sale_returns.total_effective_amount']);

            $resolutionsQuery = ReturnFinancialResolution::on('mysql_report')
                ->where('customer_id', $customer->id)
                ->whereIn('site_id', $targetSites)
                ->whereIn('status', ['APPROVED_PENDING_PAYOUT', 'SETTLED']);
            if ($fromUtc !== null) {
                $resolutionsQuery->where('posted_at', '>=', $fromUtc);
            }
            if ($toUtc !== null) {
                $resolutionsQuery->where('posted_at', '<=', $toUtc);
            }
            $resolutions = $resolutionsQuery->get(['id', 'site_id', 'debt_cancel_amount', 'refund_amount']);

            $snapshotsQuery = SaleSettlementSnapshot::on('mysql_report')
                ->where('customer_id', $customer->id)
                ->whereIn('site_id', $targetSites)
                ->where('status', 'POSTED');
            if ($fromUtc !== null) {
                $snapshotsQuery->where('posted_at', '>=', $fromUtc);
            }
            if ($toUtc !== null) {
                $snapshotsQuery->where('posted_at', '<=', $toUtc);
            }
            $settlementSnapshots = $snapshotsQuery->get(['id', 'site_id', 'paid_at_checkout', 'debt_added_at_checkout']);

            $entriesQuery = ReceivableEntry::on('mysql_report')
                ->where('customer_id', $customer->id)
                ->whereIn('site_id', $targetSites);
            if ($fromUtc !== null) {
                $entriesQuery->where('posted_at', '>=', $fromUtc);
            }
            if ($toUtc !== null) {
                $entriesQuery->where('posted_at', '<=', $toUtc);
            }

            $allEntriesForTotals = (clone $entriesQuery)->get(['site_id', 'entry_type', 'signed_amount']);
            $openingEntries = ReceivableEntry::on('mysql_report')
                ->where('customer_id', $customer->id)
                ->whereIn('site_id', $targetSites)
                ->where('entry_type', 'OPENING')
                ->get(['site_id', 'signed_amount']);

            $totalOpeningDebt = Money::of('0');
            $totalSales = Money::of('0');
            $totalReturns = Money::of('0');
            $totalReturnDebtCancel = Money::of('0');
            $totalReturnRefund = Money::of('0');
            $totalPaidAtCheckout = Money::of('0');
            $totalDebtCollection = Money::of('0');
            $totalAdjustment = Money::of('0');
            $totalCorrection = Money::of('0');
            $totalCurrentDebt = Money::of('0');
            $uninitializedSiteCount = 0;

            $siteRows = [];
            foreach ($sites as $site) {
                $account = $accounts->get($site->id);
                $siteSales = $sales->where('site_id', $site->id);
                $siteReturns = $returns->where('site_id', $site->id);
                $siteResolutions = $resolutions->where('site_id', $site->id);
                $siteSnapshots = $settlementSnapshots->where('site_id', $site->id);
                $siteEntries = $allEntriesForTotals->where('site_id', $site->id);
                $siteOpenings = $openingEntries->where('site_id', $site->id);

                $openingDebtAmt = Money::of('0');
                foreach ($siteOpenings as $openEntry) {
                    $openingDebtAmt = $openingDebtAmt->plus(Money::of($openEntry->signed_amount));
                }

                $salesAmt = Money::of('0');
                foreach ($siteSales as $sale) {
                    $salesAmt = $salesAmt->plus(Money::of($sale->total_amount));
                }

                $returnsAmt = Money::of('0');
                foreach ($siteReturns as $ret) {
                    $returnsAmt = $returnsAmt->plus(Money::of($ret->total_effective_amount));
                }

                $debtCancelAmt = Money::of('0');
                $refundAmt = Money::of('0');
                foreach ($siteResolutions as $res) {
                    $debtCancelAmt = $debtCancelAmt->plus(Money::of($res->debt_cancel_amount ?? '0'));
                    $refundAmt = $refundAmt->plus(Money::of($res->refund_amount ?? '0'));
                }

                $paidCheckoutAmt = Money::of('0');
                $debtAddedAmt = Money::of('0');
                foreach ($siteSnapshots as $snap) {
                    $paidCheckoutAmt = $paidCheckoutAmt->plus(Money::of($snap->paid_at_checkout));
                    $debtAddedAmt = $debtAddedAmt->plus(Money::of($snap->debt_added_at_checkout));
                }

                $debtCollectionAmt = Money::of('0');
                $adjustmentAmt = Money::of('0');
                $correctionAmt = Money::of('0');
                foreach ($siteEntries as $entry) {
                    if ($entry->entry_type === 'DEBT_COLLECTION') {
                        $debtCollectionAmt = $debtCollectionAmt->plus(Money::of($entry->signed_amount)->negated());
                    } elseif ($entry->entry_type === 'ADJUSTMENT') {
                        $adjustmentAmt = $adjustmentAmt->plus(Money::of($entry->signed_amount));
                    } elseif ($entry->entry_type === 'CORRECTION') {
                        $correctionAmt = $correctionAmt->plus(Money::of($entry->signed_amount));
                    }
                }

                $isReady = $account !== null && $account->initialization_status === 'READY';
                $currentDebt = $isReady ? $account->balance : null;
                if ($currentDebt !== null) {
                    $totalCurrentDebt = $totalCurrentDebt->plus(Money::of($currentDebt));
                } else {
                    $uninitializedSiteCount++;
                }

                $totalOpeningDebt = $totalOpeningDebt->plus($openingDebtAmt);
                $totalSales = $totalSales->plus($salesAmt);
                $totalReturns = $totalReturns->plus($returnsAmt);
                $totalReturnDebtCancel = $totalReturnDebtCancel->plus($debtCancelAmt);
                $totalReturnRefund = $totalReturnRefund->plus($refundAmt);
                $totalPaidAtCheckout = $totalPaidAtCheckout->plus($paidCheckoutAmt);
                $totalDebtCollection = $totalDebtCollection->plus($debtCollectionAmt);
                $totalAdjustment = $totalAdjustment->plus($adjustmentAmt);
                $totalCorrection = $totalCorrection->plus($correctionAmt);

                $siteRows[] = [
                    'site_id' => $site->id,
                    'site_code' => $site->code,
                    'site_name' => $site->name,
                    'account_id' => $account?->id,
                    'initialization_status' => $account->initialization_status ?? 'NOT_INITIALIZED',
                    'version' => $account->version ?? 0,
                    'opening_debt_amount' => $openingDebtAmt->toString(),
                    'current_debt' => $currentDebt,
                    'sales_count' => $siteSales->count(),
                    'sales_amount' => $salesAmt->toString(),
                    'returns_count' => $siteReturns->count(),
                    'returns_amount' => $returnsAmt->toString(),
                    'return_debt_cancel_amount' => $debtCancelAmt->toString(),
                    'return_refund_amount' => $refundAmt->toString(),
                    'paid_at_checkout_amount' => $paidCheckoutAmt->toString(),
                    'debt_added_amount' => $debtAddedAmt->toString(),
                    'debt_collection_amount' => $debtCollectionAmt->toString(),
                    'adjustment_amount' => $adjustmentAmt->toString(),
                    'settlement_correction_amount' => $correctionAmt->toString(),
                ];
            }

            $ledgerTotal = (clone $entriesQuery)->count();
            $ledgerEntries = $entriesQuery
                ->orderByDesc('posted_at')
                ->orderByDesc('sequence')
                ->orderByDesc('id')
                ->offset(($page->page - 1) * $page->perPage)
                ->limit($page->perPage)
                ->get();

            return [
                'customer' => [
                    'id' => $customer->id,
                    'code' => $customer->code,
                    'name' => $customer->name,
                    'type' => $customer->type,
                    'phone' => $customer->phone,
                    'address' => $customer->address,
                    'notes' => $customer->notes,
                    'is_active' => $customer->is_active,
                ],
                'summary' => [
                    'site_count' => count($siteRows),
                    'uninitialized_site_count' => $uninitializedSiteCount,
                    'total_opening_debt_amount' => $totalOpeningDebt->toString(),
                    'total_sales_amount' => $totalSales->toString(),
                    'total_return_amount' => $totalReturns->toString(),
                    'total_return_debt_cancel_amount' => $totalReturnDebtCancel->toString(),
                    'total_return_refund_amount' => $totalReturnRefund->toString(),
                    'total_paid_at_checkout_amount' => $totalPaidAtCheckout->toString(),
                    'total_debt_collection_amount' => $totalDebtCollection->toString(),
                    'total_adjustment_amount' => $totalAdjustment->toString(),
                    'total_settlement_correction_amount' => $totalCorrection->toString(),
                    'total_current_debt' => $totalCurrentDebt->toString(),
                ],
                'sites' => $siteRows,
                'ledger' => [
                    'total' => $ledgerTotal,
                    'page' => $page->page,
                    'per_page' => $page->perPage,
                    'data' => $this->enricher->format($ledgerEntries, includeSite: true),
                ],
            ];
        });
    }
}

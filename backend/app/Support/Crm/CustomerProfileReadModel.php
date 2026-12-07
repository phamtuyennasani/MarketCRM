<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\Customer;
use App\Models\ReceivableEntry;
use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\CatalogResource;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Receivables\Queries\ReceivableLedgerEnricher;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/** Read-only metadata, proven current debt and the same logically completed ledger prefix. */
final readonly class CustomerProfileReadModel
{
    private const int PER_PAGE = 20;

    /** Each ledger leg is visible only after its original posting/approval command completed. */
    private const array SOURCES = [
        'OPENING_RECEIVABLE' => ['opening_receivables', 'request_result_id'],
        'RECEIVABLE_ADJUSTMENT' => ['receivable_adjustments', 'request_result_id'],
        'PAYMENT_RECEIPT' => ['payment_receipts', 'request_result_id'],
        'SALE_SETTLEMENT_SNAPSHOT' => ['sale_settlement_snapshots', 'request_result_id'],
        'SETTLEMENT_CORRECTION' => ['settlement_corrections', 'approve_request_result_id'],
        'RETURN_FINANCIAL_RESOLUTION' => ['return_financial_resolutions', 'approve_request_result_id'],
    ];

    public function __construct(private CustomerProfileAccess $access, private ReadSnapshot $snapshots, private Clock $clock,
        private CustomerDebtSourceProof $proof, private ReceivableLedgerEnricher $enricher) {}

    /** @param array{customer_id:?string,site_id:?string,ledger_page:int} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        try {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');

            return $this->snapshots->run(function (Connection $db) use ($filters, $scope, $asOf): array {
                // This is one customer's assigned-site product, not a wholesale-only catalog projection.
                if (count($scope['site_ids']) > CustomerDebtSourceProof::LIMIT) {
                    throw new DomainError('CUSTOMER_DEBT_SOURCE_LIMIT', 'Phạm vi vượt giới hạn 20.000 khách-sạp; hãy chọn một sạp để thu hẹp.', 422);
                }
                $customer = $filters['customer_id'] === null ? null : Customer::on($db->getName())->findOrFail($filters['customer_id']);
                $sites = $db->table('sites')->whereIn('id', $scope['site_ids'])->orderBy('code')->orderBy('id')->get(['id', 'code', 'name']);
                if ($sites->count() !== count($scope['site_ids'])) {
                    throw new DomainError('CUSTOMER_PROFILE_SCOPE_CHANGED', 'Phạm vi sạp trong dữ liệu không còn đầy đủ. Vui lòng tải lại.', 409);
                }
                $facts = $customer === null || $scope['debt_site_ids'] === [] ? []
                    : $this->proof->capture($db, $scope['debt_site_ids'], [$customer->id], ['available' => false], $asOf)['accounts'];
                $rows = [];
                $readyAccounts = [];
                $known = 0;
                $unknown = 0;
                $unavailable = 0;
                $subtotal = BigInteger::zero();
                if ($customer !== null) {
                    foreach ($sites as $site) {
                        $allowed = in_array($site->id, $scope['debt_site_ids'], true);
                        $fact = $allowed ? ($facts[$customer->id.'|'.$site->id] ?? null) : null;
                        $ready = $allowed && ($fact['available'] ?? false) === true;
                        $reason = $ready ? null : ($allowed ? 'NOT_INITIALIZED_AT_AS_OF' : 'NO_PERMISSION');
                        $rows[] = ['site' => ['id' => $site->id, 'code' => $site->code, 'name' => $site->name],
                            'account_id' => $allowed ? ($fact['account_id'] ?? null) : null,
                            'initialization_status' => $ready ? 'READY' : $reason, 'available' => $ready,
                            'current_debt' => $ready ? $fact['current_debt'] : null, 'reason' => $reason];
                        if ($ready) {
                            $known++;
                            $subtotal = $subtotal->plus($fact['current_debt']);
                            $readyAccounts[] = $fact['account_id'];
                        } elseif ($allowed) {
                            $unknown++;
                        } else {
                            $unavailable++;
                        }
                    }
                }
                $complete = $customer !== null && $sites->isNotEmpty() && $known === $sites->count();
                $debtAvailable = $customer !== null && $scope['debt_site_ids'] !== [];
                $ledger = $this->ledger($db, $readyAccounts, $asOf, $filters['ledger_page']);
                $ledgerAvailable = $readyAccounts !== [];
                $ledgerReason = $customer === null ? 'NO_CUSTOMER' : (! $debtAvailable ? 'NO_FINANCIAL_PERMISSION'
                    : (! $ledgerAvailable ? 'NO_INITIALIZED_ACCOUNTS' : null));

                return ['as_of' => $asOf, 'filters' => [...$filters, 'ledger_page' => $ledger['pagination']['page']],
                    'capabilities' => ['manage' => $scope['manage']],
                    'scope' => ['site_ids' => $scope['site_ids'], 'customer_site_ids' => $scope['customer_site_ids'],
                        'debt_site_ids' => $scope['debt_site_ids'], 'selected_site_id' => $scope['selected_site_id'],
                        'label' => 'Công nợ trong '.count($scope['site_ids']).' sạp được phân quyền; không đại diện sạp ngoài phạm vi'],
                    'customer' => $customer === null ? null : CatalogResource::entry(CatalogKind::Customers, $customer),
                    'debt' => ['available' => $debtAvailable, 'reason' => $customer === null ? 'NO_CUSTOMER' : (! $debtAvailable ? 'NO_FINANCIAL_PERMISSION' : null),
                        'rows' => $rows, 'total' => ['available' => $complete, 'complete' => $complete,
                            'amount' => $complete ? (string) $subtotal : null, 'known_subtotal' => $known > 0 ? (string) $subtotal : null,
                            'known_site_count' => $known, 'unknown_site_count' => $unknown, 'unavailable_site_count' => $unavailable]],
                    'ledger' => ['available' => $ledgerAvailable, 'complete' => $complete, 'reason' => $ledgerReason, ...$ledger]];
            });
        } finally {
            // Primary current grants must match exactly, including newly assigned sites and permission gains.
            $this->access->assertCurrent($actor, $scope);
        }
    }

    /** @param list<string> $accountIds
     * @return array{rows:list<array<string,mixed>>,pagination:array{page:int,last_page:int,total:int,per_page:int}}
     */
    private function ledger(Connection $db, array $accountIds, string $asOf, int $requestedPage): array
    {
        if ($accountIds === []) {
            return ['rows' => [], 'pagination' => ['page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => self::PER_PAGE]];
        }
        $query = $this->ledgerQuery($db, $accountIds, $asOf);
        $total = (clone $query)->count();
        $last = max(1, intdiv($total, self::PER_PAGE) + ($total % self::PER_PAGE === 0 ? 0 : 1));
        $page = min($requestedPage, $last);
        $entries = $query->select('receivable_entries.*')->orderByDesc('receivable_entries.posted_at')->orderByDesc('receivable_entries.id')
            ->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get();
        $rows = [];
        foreach ($this->enricher->format($entries, includeSite: true) as $entry) {
            $rows[] = ['id' => $entry['id'], 'site' => $entry['site'], 'source_type' => $entry['source_type'],
                'source_id' => $entry['source_id'], 'source_code' => $entry['source_code'], 'entry_type' => $entry['entry_type'],
                'entry_label' => $entry['entry_label'], 'signed_amount' => $entry['signed_amount'],
                'posted_at' => $entry['posted_at'], 'document_url' => null];
        }

        return ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => self::PER_PAGE]];
    }

    /** SourceProof has already validated complete native sources and the continuous prefix; apply its two cutoff clocks to the page query too.
     * @param  list<string>  $accountIds
     * @return Builder<ReceivableEntry>
     */
    private function ledgerQuery(Connection $db, array $accountIds, string $asOf): Builder
    {
        $query = ReceivableEntry::on($db->getName())->whereIn('receivable_entries.account_id', $accountIds);
        $claimColumns = [];
        foreach (self::SOURCES as $type => [$table, $claimColumn]) {
            $alias = 'source_'.strtolower($type);
            $query->leftJoin($table.' as '.$alias, static function (JoinClause $join) use ($alias, $type): void {
                $join->on($alias.'.id', '=', 'receivable_entries.source_id')->where('receivable_entries.source_type', $type);
            });
            $claimColumns[] = $alias.'.'.$claimColumn;
        }
        $claimId = $db->raw('COALESCE('.implode(', ', $claimColumns).')');
        $query->join('request_results as logical_claim', static function (JoinClause $join) use ($claimId): void {
            $join->on('logical_claim.id', '=', $claimId);
        });
        $cutoff = (new DateTimeImmutable($asOf))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');

        return $query->where('receivable_entries.posted_at', '<=', $cutoff)->where('logical_claim.posted_at', '<=', $cutoff)
            ->whereNotNull('logical_claim.result_reference')->whereNotNull('logical_claim.result_payload');
    }
}

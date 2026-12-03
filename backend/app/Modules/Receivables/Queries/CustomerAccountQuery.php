<?php

declare(strict_types=1);

namespace App\Modules\Receivables\Queries;

use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\ReceivableCutoverBatch;
use App\Models\ReceivableEntry;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Http\PageParameters;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomerAccountQuery
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function filters(array $input, bool $siteRequired = true): array
    {
        if (array_diff(array_keys($input), ['site_id', 'search', 'status', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc không được hỗ trợ.']);
        }

        return Validator::make($input, ['site_id' => [$siteRequired ? 'required' : 'nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['READY', 'NOT_INITIALIZED'])]])->validate();
    }

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $siteIds
     * @return array{data:list<array<string,mixed>>,total:int}
     */
    public function listing(User $actor, array $filters, PageParameters $page, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        $siteIds ??= [$filters['site_id']];
        $this->access->authorizeSites($actor, 'payments.view', $siteIds);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            $this->access->authorizeSites($actor, 'payments.view', $siteIds);
            $query = Customer::on('mysql_report')->crossJoin('sites')->whereIn('sites.id', $siteIds)
                ->leftJoin('customer_site_accounts as a', fn ($join) => $join->on('a.customer_id', 'customers.id')->on('a.site_id', 'sites.id'));
            if (($filters['search'] ?? '') !== '') {
                $search = '%'.addcslashes($filters['search'], '\\%_').'%';
                $query->where(fn ($q) => $q->where('customers.name', 'like', $search)->orWhere('customers.code', 'like', $search));
            }
            if (($filters['status'] ?? '') === 'READY') {
                $query->where('a.initialization_status', 'READY');
            } elseif (($filters['status'] ?? '') === 'NOT_INITIALIZED') {
                $query->where(fn ($q) => $q->whereNull('a.id')->orWhere('a.initialization_status', 'NOT_INITIALIZED'));
            }
            $total = (clone $query)->count();
            $rows = $query->orderBy('customers.code')->orderBy('customers.id')->orderBy('sites.code')->forPage($page->page, $page->perPage)
                ->toBase()->get(['customers.id as customer_id', 'customers.code', 'customers.name', 'customers.is_active', 'a.id as account_id', 'sites.id as site_id',
                    'a.initialization_status', 'a.balance', 'a.version'])->map(fn ($row): array => [
                        'customer_id' => $row->customer_id, 'code' => $row->code, 'name' => $row->name, 'is_active' => (bool) $row->is_active,
                        'account_id' => $row->account_id, 'site_id' => $row->site_id, 'initialization_status' => $row->initialization_status ?? 'NOT_INITIALIZED',
                        'balance' => $row->initialization_status === 'READY' ? (string) $row->balance : null, 'version' => (int) ($row->version ?? 0),
                    ])->all();

            return ['data' => array_values($rows), 'total' => $total];
        });
    }

    /** Read-only context: a missing account remains missing until a write command.
     * @return array<string,mixed>
     */
    public function customer(User $actor, string $customerId, string $siteId): array
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.view', $siteId);

        return $this->snapshots->run(function () use ($actor, $customerId, $siteId): array {
            $this->access->authorize($actor, 'payments.view', $siteId);

            return $this->readCustomer($customerId, $siteId);
        });
    }

    /** Caller owns the report snapshot and current site authorization.
     * @return array<string,mixed>
     */
    private function readCustomer(string $customerId, string $siteId): array
    {
        $customer = Customer::on('mysql_report')->findOrFail($customerId);
        $account = CustomerSiteAccount::on('mysql_report')->where('customer_id', $customerId)->where('site_id', $siteId)->first();
        $setting = SitePaymentSetting::on('mysql_report')->where('site_id', $siteId)->first();
        $batch = $setting?->cutover_batch_id ? ReceivableCutoverBatch::on('mysql_report')->whereKey($setting->cutover_batch_id)->where('site_id', $siteId)->first() : null;
        $opening = $account ? OpeningReceivable::on('mysql_report')->where('account_id', $account->id)->first() : null;

        return ['customer_id' => $customerId, 'site_id' => $siteId, 'code' => $customer->code, 'name' => $customer->name,
            'is_active' => $customer->is_active, 'account_id' => $account?->id, 'version' => $account->version ?? 0,
            'initialization_status' => $account->initialization_status ?? 'NOT_INITIALIZED',
            'balance' => $account?->initialization_status === 'READY' ? $account->balance : null,
            'last_sequence' => (string) ($account->last_sequence ?? '0'),
            'batch' => $batch ? ['id' => $batch->id, 'state' => $batch->state, 'version' => $batch->version,
                'cutoff_at' => $batch->final_cutoff_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'legacy_basis_fingerprint' => $batch->legacy_basis_fingerprint] : null,
            'opening' => $opening ? ['id' => $opening->id, 'code' => $opening->code, 'opening_amount' => $opening->opening_amount,
                'cutoff_at' => $opening->cutoff_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'source_note' => $opening->source_note,
                'posted_at' => $opening->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'posted_by' => $opening->posted_by] : null,
        ];
    }

    /** @return array<string,mixed> */
    public function show(User $actor, string $accountId, PageParameters $page): array
    {
        $this->runtime->assertFull();
        $account = CustomerSiteAccount::query()->findOrFail($accountId);
        $this->access->authorize($actor, 'payments.view', $account->site_id);

        return $this->snapshots->run(function () use ($actor, $account, $page): array {
            $this->access->authorize($actor, 'payments.view', $account->site_id);
            $context = $this->readCustomer($account->customer_id, $account->site_id);
            $query = ReceivableEntry::on('mysql_report')->where('account_id', $account->id);

            return [...$context, 'receipt_history' => app(SettlementCorrectionQuery::class)->accountHistoryInSnapshot($actor, $account, $page),
                'ledger' => ['total' => (clone $query)->count(), 'page' => $page->page, 'per_page' => $page->perPage,
                    'data' => $query->orderByDesc('sequence')->offset(($page->page - 1) * $page->perPage)->limit($page->perPage)->get()->map(fn (ReceivableEntry $entry): array => [
                        'id' => $entry->id, 'sequence' => (string) $entry->sequence, 'entry_type' => $entry->entry_type,
                        'source_type' => $entry->source_type, 'source_id' => $entry->source_id, 'source_leg' => $entry->source_leg,
                        'signed_amount' => $entry->signed_amount, 'balance_before' => $entry->balance_before, 'balance_after' => $entry->balance_after,
                        'posted_at' => $entry->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    ])->all()]];
        });
    }
}

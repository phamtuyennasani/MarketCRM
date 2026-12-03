<?php

declare(strict_types=1);

namespace App\Livewire\Reports\Payments;

use App\Models\BusinessPeriod;
use App\Models\Customer;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\SiteAccess;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ReportOptions
{
    public function __construct(private Access $access) {}

    /** @return Collection<int,Site> */
    public function sites(User $actor, string $kind): Collection
    {
        return $this->access->siteAccess($actor, activeOnly: false)->sitesWith(FinancialReportKinds::requirements($kind));
    }

    /** @return array<string,string> */
    public function kinds(User $actor): array
    {
        if (config('crm.schema_profile') !== 'full') {
            return [];
        }

        return $this->visibleKinds($this->access->siteAccess($actor, activeOnly: false));
    }

    /** @return array<string,string> */
    private function visibleKinds(SiteAccess $access): array
    {
        return array_filter(FinancialReportKinds::LABELS,
            fn (string $kind): bool => $access->sitesWith(FinancialReportKinds::requirements($kind))->isNotEmpty(), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<array{label:string,slug:string,site_ids:list<string>}> */
    public function customerLinks(User $actor): array
    {
        if (config('crm.schema_profile') !== 'full') {
            return [];
        }
        $access = $this->access->siteAccess($actor, activeOnly: false);
        $links = [];
        foreach (['pay_receivables', 'pay_collections', 'pay_refunds'] as $kind) {
            $sites = $access->sitesWith([...FinancialReportKinds::requirements($kind), 'customers.view']);
            if ($sites->isEmpty()) {
                continue;
            }
            $slug = array_search($kind, FinancialReportKinds::SLUGS, true);
            if (is_string($slug)) {
                $links[] = ['label' => FinancialReportKinds::LABELS[$kind], 'slug' => $slug,
                    'site_ids' => array_values($sites->map(fn (Site $site): string => $site->id)->all())];
            }
        }

        return $links;
    }

    /**
     * @param  list<string>  $selectedSiteIds
     * @return array<string,mixed>
     */
    public function choices(User $actor, string $kind, array $selectedSiteIds): array
    {
        $access = $this->access->siteAccess($actor, activeOnly: false);
        $sites = $access->sitesWith(FinancialReportKinds::requirements($kind));
        $ids = $sites->whereIn('id', $selectedSiteIds)->modelKeys();
        $all = fn (string $permission): bool => $ids !== [] && $access->sitesWith([$permission])->isNotEmpty();
        $customerFilter = in_array($kind, ['pay_revenue', 'pay_collections', 'pay_receivables', 'pay_refunds'], true) && $all('customers.view');
        $sellerFilter = in_array($kind, ['pay_revenue', 'pay_collections'], true) && $all('sales.view');
        $collectorFilter = $kind === 'pay_collections' && $all('payments.view');
        $periods = BusinessPeriod::query()->whereHas('participants', fn ($query) => $query->whereIn('site_id', $ids))
            ->orderByDesc('start_date')->orderBy('id')->limit(500)->get(['id', 'label', 'start_date']);
        $customers = $customerFilter ? Customer::query()->orderBy('code')->orderBy('id')->limit(500)->get(['id', 'code', 'name']) : new Collection;
        // Historical actors come from authorized source documents. A removed
        // assignment or disabled employee does not erase their historical name.
        $sellers = $sellerFilter ? User::query()->whereIn('id', DB::table('sales')->whereIn('site_id', $ids)->select('seller_id'))
            ->orderBy('name')->orderBy('id')->limit(500)->get(['id', 'name']) : new Collection;
        $collectors = $collectorFilter ? User::query()->whereIn('id', DB::table('payment_receipts')->whereIn('site_id', $ids)->where('status', 'POSTED')->select('posted_by'))
            ->orderBy('name')->orderBy('id')->limit(500)->get(['id', 'name']) : new Collection;
        $kinds = $this->visibleKinds($access);

        return compact('sites', 'periods', 'customers', 'sellers', 'collectors', 'customerFilter', 'sellerFilter', 'collectorFilter', 'kinds');
    }
}

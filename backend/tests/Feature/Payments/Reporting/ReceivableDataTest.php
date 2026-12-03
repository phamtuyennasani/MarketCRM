<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Reporting;

use App\Models\Customer;
use App\Models\Lot;
use App\Models\Site;
use App\Models\StockCount;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Financial\Services\ReceivableReportData;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;
use Tests\Unit\Shared\FrozenClock;

final class ReceivableDataTest extends CashCloseCommandTestCase
{
    public function test_cn25_common_historical_instant_reads_ledger_prefix_and_never_current_account_balance(): void
    {
        $this->prepareCheckout();
        $t0 = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T11:00:00Z')));
        $this->collect('200000', 'b18-history-collection');
        $t1 = app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z');
        $before = $this->rowDigests();
        $old = $this->capture($t0);
        $current = $this->capture($t1);
        $this->assertSame(['1000000', '0', '1000000'], [$old['summary']['increase_amount'], $old['summary']['decrease_amount'], $old['summary']['closing_amount']]);
        $this->assertSame(['1000000', '200000', '800000'], [$current['summary']['increase_amount'], $current['summary']['decrease_amount'], $current['summary']['closing_amount']]);
        $period = $this->capture($t1, [$this->checkoutSession->business_period_id]);
        $this->assertSame(['1000000', '-200000', '800000'], [$period['summary']['opening_amount'], $period['summary']['movement_amount'], $period['summary']['closing_amount']]);
        $this->assertCount(1, $period['rows'][0]['entries']);
        $this->assertSame('DEBT_COLLECTION', $period['rows'][0]['entries'][0]['entry_type']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_cn11_one_customer_four_sites_uses_one_snapshot_and_counts_one_customer_four_ready_accounts(): void
    {
        $sites = [$this->site, Site::factory()->create(), Site::factory()->create(), Site::factory()->create()];
        $this->actor->sites()->sync(array_map(fn (Site $site): string => $site->id, $sites));
        foreach (['1000000', '2000000', '0', '500000'] as $index => $amount) {
            $this->site = $sites[$index];
            $this->frozen();
            $this->opening($amount, 'b18-four-site-opening-'.$index);
        }
        $filters = ['site_ids' => array_map(fn (Site $site): string => $site->id, $sites), 'customer_id' => $this->customer->id,
            'as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), 'mode' => 'EFFECTIVE'];
        $before = $this->rowDigests();
        $result = app(ReadSnapshot::class)->run(fn (Connection $db): array => app(ReceivableReportData::class)->capture($db, $filters, null));
        $this->assertSame(['3500000', 1, 4, 0, true], [$result['summary']['closing_amount'], $result['summary']['customer_count'],
            $result['summary']['ready_accounts'], $result['summary']['unknown_accounts'], $result['summary']['complete']]);
        $amounts = array_column($result['rows'], 'closing_amount');
        sort($amounts, SORT_STRING);
        $this->assertSame(['0', '1000000', '2000000', '500000'], $amounts);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_missing_account_is_unknown_instead_of_zero_and_read_creates_no_financial_state(): void
    {
        $this->prepareCheckout('0');
        $missing = Customer::factory()->create();
        $filters = ['site_ids' => [$this->site->id], 'customer_id' => $missing->id,
            'as_of' => app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z'), 'mode' => 'EFFECTIVE'];
        $before = $this->rowDigests();
        $result = app(ReadSnapshot::class)->run(fn (Connection $db): array => app(ReceivableReportData::class)->capture($db, $filters, null));
        $this->assertSame([false, 1, 0], [$result['summary']['complete'], $result['summary']['unknown_accounts'], $result['summary']['ready_accounts']]);
        $this->assertNull($result['rows'][0]['closing_amount']);
        $this->assertNull($result['rows'][0]['account_id']);
        $this->assertFalse($result['rows'][0]['available']);
        $this->assertSame($before, $this->rowDigests());
    }

    /** @param list<string>|null $periods
     * @return array<string,mixed>
     */
    private function capture(string $asOf, ?array $periods = null): array
    {
        return app(ReadSnapshot::class)->run(fn (Connection $db): array => app(ReceivableReportData::class)->capture($db,
            ['site_ids' => [$this->site->id], 'customer_id' => $this->customer->id, 'as_of' => $asOf, 'mode' => 'EFFECTIVE'], $periods));
    }

    /** Each site's committed stock commands need distinct request keys and lot codes.
     * @param  list<string>  $quantities
     */
    protected function stock(array $quantities = ['8', '30']): void
    {
        $prefix = 'b18-stock-'.$this->site->id;
        $lines = [];
        foreach ($quantities as $index => $qty) {
            $lines[] = ['lot_code' => $prefix.'-'.$index, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => $qty,
                'origin_received_at' => '2026-11-20T01:00:00Z'];
        }
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, $prefix.'-save', ['site_id' => $this->site->id,
            'code' => $prefix, 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '38.000', 'lines' => $lines]);
        app(PostOpeningBalance::class)->handle($this->actor, $prefix.'-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b18-stock-period', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b18-stock-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, $prefix.'-open', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];
        $this->lots = array_values(Lot::query()->orderBy('fifo_at')->orderBy('id')->get()->all());
    }

    protected function beginCount(string $key = 'count-begin'): StockCount
    {
        return parent::beginCount($key.'-'.$this->site->id);
    }

    /** @param array<string,array<string,mixed>> $changes */
    protected function saveCount(StockCount $count, array $changes = [], string $key = 'count-save'): StockCount
    {
        return parent::saveCount($count, $changes, $key.'-'.$this->site->id);
    }

    /** @return array<string,mixed> */
    protected function closeCount(StockCount $count, string $key = 'count-close'): array
    {
        return parent::closeCount($count, $key.'-'.$this->site->id);
    }
}

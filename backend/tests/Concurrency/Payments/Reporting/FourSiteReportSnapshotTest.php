<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Reporting;

use App\Models\Lot;
use App\Models\PaymentReceipt;
use App\Models\Site;
use App\Models\StockCount;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

final class FourSiteReportSnapshotTest extends CashCloseCommandTestCase
{
    public function test_cn11_one_customer_four_sites_remains_3500000_in_one_rr_while_actual_200000_collection_commits(): void
    {
        $sites = [$this->site, Site::factory()->create(), Site::factory()->create(), Site::factory()->create()];
        $ids = array_map(fn (Site $site): string => $site->id, $sites);
        $this->actor->sites()->sync($ids);
        foreach (['1000000', '2000000', '0', '500000'] as $index => $amount) {
            $this->site = $sites[$index];
            $this->frozen();
            $this->opening($amount, 'b18-four-race-opening-'.$index);
        }
        $this->activateFixture();
        $this->checkoutSession = $this->openCash(key: 'b18-four-race-cash');
        $this->shift = $this->checkoutSession->shift_id;
        $collection = $this->confirmCollection($this->collectionInput('200000'));
        $race = (new FourSiteReportProcessHarness)->run('financial_four_site_rr_collection', ['site_id' => $this->site->id,
            'site_ids' => $ids, 'shift_id' => $this->shift, 'account_id' => $this->account()->id, 'customer_id' => $this->customer->id,
            'actor_id' => $this->actor->id, 'collection' => $collection]);
        $this->assertNotSame($race['a']['pid'], $race['b']['pid']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        $this->assertTrue($race['a']['snapshot_observed']);
        $snapshot = $race['a']['result'];
        $this->assertSame('REPEATABLE-READ', $snapshot['before']['isolation']);
        $this->assertSame($snapshot['before']['report_connection_id'], $snapshot['after']['report_connection_id']);
        $this->assertSame(['3500000', 1, 4, 0, true], [$snapshot['before']['debt']['closing_amount'], $snapshot['before']['debt']['customer_count'],
            $snapshot['before']['debt']['ready_accounts'], $snapshot['before']['debt']['unknown_accounts'], $snapshot['before']['debt']['complete']]);
        $this->assertSame(['3300000', 1, 4, 0, true], [$snapshot['after']['debt']['closing_amount'], $snapshot['after']['debt']['customer_count'],
            $snapshot['after']['debt']['ready_accounts'], $snapshot['after']['debt']['unknown_accounts'], $snapshot['after']['debt']['complete']]);
        $before = array_column($snapshot['before']['rows'], 'closing_amount', 'site_id');
        $after = array_column($snapshot['after']['rows'], 'closing_amount', 'site_id');
        foreach (['1000000', '2000000', '0', '500000'] as $index => $amount) {
            $this->assertSame($amount, $before[$sites[$index]->id]);
            $this->assertSame($index === 3 ? '300000' : $amount, $after[$sites[$index]->id]);
        }
        $this->assertSame(['POSTED', '200000'], [$race['b']['result']['status'], $race['b']['result']['retained_amount']]);
        $this->assertSame(1, PaymentReceipt::query()->count());
        $this->assertSame(['300000', '200000'], [$this->account()->balance, $this->checkoutSession->fresh()->posted_balance]);
        foreach ($race as $worker) {
            $this->assertSame([0, 0, 1], [$worker['transaction_level'], $worker['report_transaction_level'], $worker['foreign_key_checks']]);
        }
        $this->assertLedgersReconcile();
    }

    /** Actual per-site core stock/close commands, with unique keys and lot codes.
     * @param  list<string>  $quantities
     */
    protected function stock(array $quantities = ['8', '30']): void
    {
        $prefix = 'b18-four-race-stock-'.$this->site->id;
        $lines = [];
        foreach ($quantities as $index => $qty) {
            $lines[] = ['lot_code' => $prefix.'-'.$index, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => $qty,
                'origin_received_at' => '2026-11-20T01:00:00Z'];
        }
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, $prefix.'-save', ['site_id' => $this->site->id,
            'code' => $prefix, 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '38.000', 'lines' => $lines]);
        app(PostOpeningBalance::class)->handle($this->actor, $prefix.'-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'b18-four-race-stock-period', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'b18-four-race-stock-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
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

<?php

namespace Tests\Feature\Core\Sales;

use App\Models\Customer;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Support\Clock\Clock;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use Closure;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class PostSaleTest extends SalesTestCase
{
    private function expectDomain(string $code, Closure $write): void
    {
        try {
            $write();
            $this->fail('Expected business failure '.$code);
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }

    public function test_ac11_preview_reserves_nothing_and_post_sells_8_then_4_with_one_sale_and_exact_ledger(): void
    {
        $this->stock();
        $preview = app(PreviewSale::class)->handle($this->actor, $this->input());
        $this->assertSame(['8.000', '4.000'], array_column($preview['groups'][0]['items'], 'qty'));
        $this->assertSame('180000', $preview['total_amount']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $result = $this->postSale([...$this->input(), 'preview_token' => $preview['preview_token']]);
        $sale = Sale::query()->sole();
        $this->assertSame($sale->id, $result['document_id']);
        $this->assertSame('12.000', $sale->total_qty);
        $this->assertSame('180000', $sale->total_amount);
        $this->assertSame('RETAIL', $sale->sale_kind);
        $this->assertNull($sale->customer_id);
        $this->assertSame(['8.000', '4.000'], $sale->items()->orderBy('line_no')->pluck('qty')->all());
        $this->assertSame(['120000', '60000'], $sale->items()->orderBy('line_no')->pluck('line_amount')->all());
        $this->assertSame('0.000', StockBalance::query()->where('lot_id', $this->lots[0]->id)->sole()->qty);
        $this->assertSame('26.000', StockBalance::query()->where('lot_id', $this->lots[1]->id)->sole()->qty);
        $this->assertSame(['-8.000', '-4.000'], StockMovement::query()->where('event_type', 'SALE')->orderBy('line_no')->pluck('qty_delta')->all());
        $this->assertDatabaseCount('sale_groups', 1);
        $this->assertDatabaseCount('stock_events', 2);
        $this->assertNull($this->lots[0]->fresh()->current_cost_version_id, 'Unknown cost must not block a stock-only sale.');
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_ac52_rounding_uses_group_total_and_largest_fraction_then_fifo_for_a_tie(): void
    {
        $this->stock(['1.015', '2.015']);
        $result = $this->postSale($this->confirmed($this->input('3.030', '12500')));
        $this->assertSame('37875', $result['total_amount']);
        $this->assertSame(['12688', '25187'], SaleItem::query()->orderBy('line_no')->pluck('line_amount')->all());
        $this->assertSame(['1', '0'], SaleItem::query()->orderBy('line_no')->pluck('rounding_allocation')->all());
        $this->assertSame(['12687.5000000', '25187.5000000'], SaleItem::query()->orderBy('line_no')->pluck('exact_amount')->all());
        $this->assertSame('37875', SaleGroup::query()->sole()->confirmed_amount);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_two_prices_for_one_product_share_virtual_stock_and_keep_independent_groups(): void
    {
        $this->stock();
        $input = $this->input('3', '10000');
        $input['groups'][] = ['product_id' => $this->product->id, 'total_qty' => '9', 'unit_price' => '15000'];
        $result = $this->postSale($this->confirmed($input));
        $this->assertSame('165000', $result['total_amount']);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_groups', 2);
        $this->assertSame(['3.000', '5.000', '4.000'], SaleItem::query()->orderBy('line_no')->pluck('qty')->all());
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_changed_stock_requires_an_explicit_new_preview_even_when_enough_stock_remains(): void
    {
        $this->stock();
        $old = $this->confirmed();
        $this->postSale($this->confirmed($this->input('1')), 'other-sale');
        $this->expectDomain('STOCK_CHANGED', fn () => $this->postSale($old));
        $this->assertDatabaseCount('sales', 1);
        $this->assertFalse(RequestResult::query()->where('operation', PostSale::OPERATION)->where('request_key', 'sale-first')->exists());
        $new = $this->confirmed();
        $result = $this->postSale($new);
        $this->assertSame(['7.000', '5.000'], Sale::query()->whereKey($result['document_id'])->sole()->items()->orderBy('line_no')->pluck('qty')->all());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_ac15_ac50_replay_after_expiry_closed_shift_and_lost_create_right_returns_original_before_state_checks(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $first = $this->postSale($input);
        Shift::query()->whereKey($this->shift)->update(['status' => 'CLOSED', 'closed_by' => $this->actor->id, 'closed_at' => app(Clock::class)->now()->modify('+1 hour')]);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T10:00:00Z')));
        $role = Role::query()->where('code', 'manager')->sole();
        $role->permissions()->detach($role->permissions()->where('code', 'sales.create')->sole());
        $this->assertEquals($first, $this->postSale($input));
        $lookup = app(RequestResultLookup::class)->handle($this->actor, ['operation' => PostSale::OPERATION, 'request_key' => 'sale-first', 'site_id' => $this->site->id]);
        $this->assertSame($first['document_id'], $lookup['document_id']);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('stock_events', 2);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
        $role->permissions()->detach($role->permissions()->where('code', 'sales.view')->sole());
        $this->expectException(AuthorizationException::class);
        $this->postSale($input);
    }

    public function test_ac16_same_key_with_changed_cart_is_conflict_and_does_not_create_another_sale(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $this->postSale($input);
        $input['groups'][0]['total_qty'] = '13';
        $this->expectDomain('REQUEST_KEY_CONFLICT', fn () => $this->postSale($input));
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
    }

    public function test_failure_after_movement_rolls_back_sale_lines_stock_and_request_claim_then_same_key_can_retry(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, function (StockMovement $movement): void {
            if ($movement->event_type === 'SALE') {
                throw new RuntimeException('Injected failure after sale movement');
            }
        });
        try {
            $this->postSale($input);
            $this->fail('The injected failure must escape.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected failure after sale movement', $error->getMessage());
        } finally {
            Event::forget($event);
        }
        foreach (['sales', 'sale_groups', 'sale_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
        $this->assertFalse(RequestResult::query()->where('operation', PostSale::OPERATION)->exists());
        $this->postSale($input);
        $this->assertDatabaseCount('sales', 1);
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_client_cannot_override_fifo_money_actor_tare_or_decimal_precision(): void
    {
        $this->stock();
        foreach ([['groups.0.total_qty', 12.35], ['groups.0.total_qty', '0'], ['groups.0.total_qty', '12.3501'], ['groups.0.unit_price', '-1'],
            ['groups.0.unit_price', 15000], ['groups.0.lot_id', $this->lots[1]->id], ['total_amount', '1'], ['seller_id', $this->actor->id], ['tare_qty', '1']] as [$field, $value]) {
            $input = $this->input();
            data_set($input, $field, $value);
            try {
                app(PreviewSale::class)->handle($this->actor, $input);
                $this->fail('Forged input must fail at '.$field);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_events', 1);
    }

    public function test_wholesale_requires_an_active_wholesale_profile_and_retail_does_not_require_one(): void
    {
        $this->stock();
        $input = [...$this->input(), 'sale_kind' => 'WHOLESALE'];
        foreach ([null, Customer::factory()->create(['type' => 'RETAIL'])->id, Customer::factory()->create(['type' => 'WHOLESALE', 'is_active' => false])->id] as $customer) {
            try {
                app(PreviewSale::class)->handle($this->actor, [...$input, 'customer_id' => $customer]);
                $this->fail('Wholesale needs an active wholesale profile.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('customer_id', $error->errors());
            }
        }
        $customer = Customer::factory()->create(['type' => 'WHOLESALE']);
        $this->postSale($this->confirmed([...$input, 'customer_id' => $customer->id]));
        $this->assertSame('WHOLESALE', Sale::query()->sole()->sale_kind);
        $this->assertSame($customer->id, Sale::query()->sole()->customer_id);
    }

    public function test_site_scope_does_not_borrow_from_other_sites_and_hold_is_not_sellable(): void
    {
        $this->stock();
        StockBalance::query()->where('lot_id', $this->lots[1]->id)->update(['condition' => 'HOLD']);
        $this->expectDomain('INSUFFICIENT_STOCK', fn () => app(PreviewSale::class)->handle($this->actor, $this->input()));
        $other = Site::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(PreviewSale::class)->handle($this->actor, [...$this->input(), 'site_id' => $other->id]);
    }

    public function test_preview_token_cannot_be_changed_shared_with_another_actor_or_used_after_expiry(): void
    {
        $this->stock();
        $input = $this->confirmed();
        $bad = [...$input, 'notes' => 'Cart changed after confirmation'];
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->postSale($bad, 'changed-cart'));
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => $this->postSale([...$input, 'preview_token' => 'bad-token'], 'tampered-token'));
        $other = User::factory()->create();
        $other->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $other->sites()->attach($this->site);
        $this->expectDomain('SALE_PREVIEW_INVALID', fn () => app(PostSale::class)->handle($other, 'other-actor', $input));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:05:00.123456Z')));
        $this->expectDomain('SALE_PREVIEW_EXPIRED', fn () => $this->postSale($input));
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame('38.000', StockBalance::query()->sum('qty'));
    }

    public function test_ac19_local_10_kg_cannot_sell_15_even_when_the_authorized_market_total_is_60(): void
    {
        $this->stock(['10']);
        $otherSite = Site::factory()->create();
        $this->actor->sites()->attach($otherSite);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'other-site-opening-save', [
            'site_id' => $otherSite->id, 'code' => 'OTHER-SITE-OPENING', 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '50',
            'lines' => [['lot_code' => 'OTHER-SITE-LOT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '50', 'origin_received_at' => '2026-11-19T01:00:00Z']],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'other-site-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $this->assertSame('60.000', StockBalance::query()->sum('qty'));
        $this->expectDomain('INSUFFICIENT_STOCK', fn () => app(PreviewSale::class)->handle($this->actor, $this->input('15')));
        $this->assertSame('10.000', StockBalance::query()->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id))->sum('qty'));
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(0, StockEvent::query()->where('type', 'SALE')->count());
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_confirmed_12_350_kg_is_net_and_zero_sale_price_is_valid(): void
    {
        $this->stock();
        $result = $this->postSale($this->confirmed($this->input('12.350', '0')));
        $this->assertSame('12.350', $result['total_qty']);
        $this->assertSame('0', $result['total_amount']);
        $this->assertSame(['8.000', '4.350'], SaleItem::query()->orderBy('line_no')->pluck('qty')->all());
        $this->assertSame('25.650', StockBalance::query()->sum('qty'));
        $this->artisan('crm:reconcile-inventory')->assertSuccessful();
    }

    public function test_stock_source_cannot_post_a_different_quantity_than_the_immutable_sale(): void
    {
        $this->stock();
        $result = $this->postSale();
        $sale = Sale::query()->whereKey($result['document_id'])->sole();
        $original = StockMovement::query()->where('event_id', $result['stock_event_id'])->orderBy('line_no')->firstOrFail();
        $line = $original->only(['site_id', 'location_id', 'lot_id', 'condition', 'qty_delta', 'shift_id', 'business_period_id']);
        $this->expectDomain('STOCK_SOURCE_LINES_MISMATCH', fn () => DB::transaction(fn () => app(PostStockEvent::class)->post($this->actor, 'SALE', 'SALE', $sale->id, 'forged-source', [[...$line, 'qty_delta' => '-1']])));
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
        $this->assertDatabaseCount('stock_events', 2);
    }
}

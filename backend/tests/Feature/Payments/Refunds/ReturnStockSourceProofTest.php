<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockEvent;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Sources\ReturnStockSourceProof;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Core\SaleReturns\SaleReturnTestCase;
use Tests\Support\Legacy\LegacySaleReturnFinancialBridge;

/** Real stock-only B08 commands prove origin, not public B16 approval acceptance. */
final class ReturnStockSourceProofTest extends SaleReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Construct actual pre-cutover STOCK_ONLY B08 history. The production
        // null bridge is used only for these legacy fixture writes; the real
        // full-profile ReturnStockSourceProof remains the object under test.
        $this->app->bind(SaleReturnFinancialBridge::class, LegacySaleReturnFinancialBridge::class);
    }

    private function sold(string $qty = '5', string $price = '10'): Sale
    {
        $this->stock(['10']);

        return $this->sale($qty, $price);
    }

    /** @return array<string,mixed> */
    private function proof(string $kind, string $id): array
    {
        return app(ReturnStockSourceProof::class)->read($kind, $id, 'mysql')->body;
    }

    private function request(string $id): RequestResult
    {
        return RequestResult::query()->where('result_reference', $id)->sole();
    }

    public function test_historical_return_rebuilds_tied_time_price_chain_and_destroy_without_later_source_drift(): void
    {
        $sale = $this->sold('3');
        $item = $sale->items()->sole();
        $first = $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE']], 'origin-first');
        $this->reprice($sale, '8');
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $second = $this->receive($sale, [
            ['sale_item_id' => $item->id, 'qty' => '0.5', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $item->id, 'qty' => '0.5', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id],
        ], 'origin-second');
        $before = $this->proof('RETURN', $second['document_id']);
        $this->assertSame('8', $before['return_value']);
        $this->assertSame('10', $this->proof('RETURN', $first['document_id'])['return_value']);
        $this->receive($sale, [['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'HOLD']], 'origin-third');
        $counts = [DB::table('request_results')->count(), DB::table('stock_events')->count(), DB::table('stock_movements')->count(), DB::table('return_financial_resolutions')->count()];
        $this->assertSame($before, $this->proof('RETURN', $second['document_id']));
        $this->assertSame($before, app(ReadSnapshot::class)->run(fn (): array => app(ReturnStockSourceProof::class)->read('RETURN', $second['document_id'])->body));
        $this->assertSame($counts, [DB::table('request_results')->count(), DB::table('stock_events')->count(), DB::table('stock_movements')->count(), DB::table('return_financial_resolutions')->count()]);
    }

    public function test_void_rebuilds_full_original_quantity_and_effective_price_revenue(): void
    {
        $sale = $this->sold();
        $this->reprice($sale, '8');
        $void = $this->voidSale($sale);
        $body = $this->proof('VOID', $void['document_id']);
        $this->assertSame('40', $body['return_value']);
        $this->assertSame($sale->shift_id, $body['source_shift_id']);
        $this->assertSame($this->request($void['document_id'])->id, $body['source_request_result_id']);
        $this->assertSame('VOID', $body['source_kind']);
    }

    public function test_matching_forged_header_line_and_result_amounts_do_not_replace_cumulative_allocation(): void
    {
        $sale = $this->sold();
        $returned = $this->receive($sale);
        $this->domain('REFUND_STOCK_RETURN', function () use ($returned): void {
            $document = SaleReturn::query()->findOrFail($returned['document_id']);
            $document->update(['total_original_amount' => '19', 'total_effective_amount' => '19']);
            $document->lines()->sole()->update(['allocated_return_amount' => '19', 'effective_return_amount' => '19']);
            $request = $this->request($document->id);
            $request->update(['result_payload' => [...$request->result_payload, 'total_original_amount' => '19', 'total_effective_amount' => '19']]);
            $this->proof('RETURN', $document->id);
        });
    }

    public function test_original_stock_movement_must_match_real_receipt_quantity(): void
    {
        $returned = $this->receive($this->sold());
        $this->domain('REFUND_STOCK_EVENT', function () use ($returned): void {
            $event = StockEvent::query()->where('source_document_type', 'SALE_RETURN')->where('source_document_id', $returned['document_id'])->sole();
            $event->movements()->sole()->update(['qty_delta' => '1.000']);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_full_original_result_rejects_extra_financial_or_private_payload_fields(): void
    {
        $returned = $this->receive($this->sold());
        $this->domain('REFUND_STOCK_CLAIM', function () use ($returned): void {
            $request = $this->request($returned['document_id']);
            $request->update(['result_payload' => [...$request->result_payload, 'cash_balance' => '999999']]);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_unbound_auto_financial_resolution_id_cannot_be_inserted_in_original_result(): void
    {
        $returned = $this->receive($this->sold());
        $this->domain('REFUND_STOCK_CLAIM', function () use ($returned): void {
            $request = $this->request($returned['document_id']);
            $request->update(['result_payload' => [...$request->result_payload, 'financial_resolution_id' => (string) Str::uuid()]]);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_stock_event_key_is_bound_to_the_original_operation_request_and_source(): void
    {
        $returned = $this->receive($this->sold());
        $this->domain('REFUND_STOCK_CLAIM', function () use ($returned): void {
            StockEvent::query()->where('source_document_type', 'SALE_RETURN')->where('source_document_id', $returned['document_id'])
                ->update(['idempotency_key' => hash('sha256', 'another request')]);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_same_pending_outer_auto_claim_preserves_facts_and_every_other_read_rejects_it(): void
    {
        $returned = $this->receive($this->sold());
        $before = $this->proof('RETURN', $returned['document_id']);
        $request = $this->request($returned['document_id']);
        DB::transaction(function () use ($returned, $request, $before): void {
            $request->update(['result_reference' => null, 'result_payload' => null, 'posted_at' => null]);
            $raw = (array) DB::table('request_results')->where('id', $request->id)->first();
            $current = CurrentRefundClaim::fromRow($raw, new CommandContext($request->actor_user_id, $request->operation, $request->request_key, $request->site_id));
            $this->assertSame($before, app(ReturnStockSourceProof::class)->read('RETURN', $returned['document_id'], 'mysql', true, $current)->body);
            $this->domain('REFUND_STOCK_CLAIM', fn () => $this->proof('RETURN', $returned['document_id']));
        });
    }

    public function test_pending_manual_register_claim_never_authorizes_an_uncommitted_original_stock_source(): void
    {
        $returned = $this->receive($this->sold());
        $request = $this->request($returned['document_id']);
        $this->domain('REFUND_STOCK_CLAIM', function () use ($returned, $request): void {
            $request->update(['result_reference' => null, 'result_payload' => null, 'posted_at' => null]);
            $register = RequestResult::query()->create(['operation' => RefundCommandResult::REGISTER, 'request_key' => 'manual-does-not-own-stock',
                'actor_user_id' => $this->actor->id, 'site_id' => $this->site->id, 'payload_hash' => hash('sha256', 'manual')]);
            $raw = (array) DB::table('request_results')->where('id', $register->id)->first();
            $current = CurrentRefundClaim::fromRow($raw, new CommandContext($this->actor->id, $register->operation, $register->request_key, $this->site->id));
            app(ReturnStockSourceProof::class)->read('RETURN', $returned['document_id'], 'mysql', true, $current);
        });
    }

    public function test_forged_history_prefix_is_rejected_even_if_the_current_money_and_stock_match(): void
    {
        $returned = $this->receive($this->sold());
        $this->domain('REFUND_STOCK_HISTORY', function () use ($returned): void {
            SaleReturn::query()->whereKey($returned['document_id'])->update(['source_fingerprint' => hash('sha256', 'invented history')]);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_original_sale_claim_and_outbound_stock_are_part_of_the_source_proof(): void
    {
        $sale = $this->sold();
        $returned = $this->receive($sale);
        $this->domain('REFUND_STOCK_SALE_CLAIM', function () use ($sale, $returned): void {
            $request = $this->request($sale->id);
            $request->update(['result_payload' => [...$request->result_payload, 'total_amount' => '1']]);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_each_old_price_and_return_claim_is_proved_in_the_historical_prefix(): void
    {
        $sale = $this->sold();
        $price = $this->reprice($sale, '8');
        $returned = $this->receive($sale);
        $this->domain('REFUND_STOCK_CLAIM', function () use ($price, $returned): void {
            $request = $this->request($price['document_id']);
            $request->update(['result_payload' => [...$request->result_payload, 'total_revenue_delta' => '-1']]);
            $this->proof('RETURN', $returned['document_id']);
        });
    }

    public function test_same_item_older_real_price_basis_cannot_replace_the_exact_current_basis(): void
    {
        $sale = $this->sold();
        $this->reprice($sale, '8', 'basis-one');
        $first = $this->receive($sale, key: 'basis-first-return');
        $oldBasis = SaleReturn::query()->findOrFail($first['document_id'])->lines()->sole()->price_basis_id;
        $this->reprice($sale, '6', 'basis-two');
        $second = $this->receive($sale, lines: [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'SELLABLE']], key: 'basis-second-return');
        $this->domain('REFUND_STOCK_RETURN', function () use ($second, $oldBasis): void {
            SaleReturn::query()->findOrFail($second['document_id'])->lines()->sole()->update(['price_basis_id' => $oldBasis]);
            $this->proof('RETURN', $second['document_id']);
        });
    }

    public function test_cumulative_rounding_accepts_zero_value_fragments_and_preserves_the_total_original_amount(): void
    {
        $sale = $this->sold('0.003', '333.3333');
        $line = ['sale_item_id' => $sale->items()->sole()->id, 'qty' => '0.001', 'disposition' => 'SELLABLE'];
        $first = $this->receive($sale, [$line], 'rounding-one');
        $second = $this->receive($sale, [$line], 'rounding-two');
        $third = $this->receive($sale, [$line], 'rounding-three');
        $this->assertSame(['0', '1', '0'], array_map(fn (array $result): string => $this->proof('RETURN', $result['document_id'])['return_value'], [$first, $second, $third]));
    }

    public function test_complete_prefix_proves_trailing_price_and_historical_prefix_survives_later_returns(): void
    {
        $sale = $this->sold();
        $returned = $this->receive($sale);
        $registered = $this->proof('RETURN', $returned['document_id']);
        $price = $this->reprice($sale, '8');
        $proof = app(ReturnStockSourceProof::class);
        $captured = $proof->completePrefix('RETURN', $returned['document_id'], 'mysql');
        $this->assertSame($price['document_id'], $captured['prefix']['corrections'][0]['id']);
        $this->assertSame($registered, $this->proof('RETURN', $returned['document_id']));
        $hash = app(CanonicalPayload::class)->hash($captured);
        $this->receive($sale, [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'SELLABLE']], 'after-captured-prefix');
        $this->assertSame($captured, $proof->historicalPrefix('RETURN', $returned['document_id'], $hash, 'mysql'));
        $this->assertNotSame($captured, $proof->completePrefix('RETURN', $returned['document_id'], 'mysql'));
    }

    public function test_complete_prefix_rejects_corrupt_trailing_price_claim_without_rewriting_historical_registration(): void
    {
        $sale = $this->sold();
        $returned = $this->receive($sale);
        $registered = $this->proof('RETURN', $returned['document_id']);
        $price = $this->reprice($sale, '8');
        $claim = $this->request($price['document_id']);
        $claim->update(['result_payload' => [...$claim->result_payload, 'total_revenue_delta' => '-1']]);
        $this->assertSame($registered, $this->proof('RETURN', $returned['document_id']));
        $this->domain('REFUND_STOCK_CLAIM', fn () => app(ReturnStockSourceProof::class)->completePrefix('RETURN', $returned['document_id'], 'mysql'));
    }

    public function test_historical_prefix_rejects_arbitrary_fingerprint_instead_of_accepting_a_supplied_snapshot(): void
    {
        $returned = $this->receive($this->sold());
        $this->domain('REFUND_STOCK_HISTORY', fn () => app(ReturnStockSourceProof::class)->historicalPrefix(
            'RETURN', $returned['document_id'], hash('sha256', 'invented prefix'), 'mysql'));
    }
}

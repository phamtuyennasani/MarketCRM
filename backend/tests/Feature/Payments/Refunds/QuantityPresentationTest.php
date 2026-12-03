<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Livewire\ReturnFinancialResolutions\ReviewForm;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\RefundObligation;
use App\Models\Sale;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Livewire\Livewire;

/** Real stock prefixes and commands; no presentation fixture substitutes the quantity source proof. */
class QuantityPresentationTest extends RefundsApiTestCase
{
    public function test_fractional_source_quantity_is_exact_in_safe_http_preview_and_livewire_review_without_writes(): void
    {
        $this->prepareCheckout();
        $checkout = $this->checkout();
        $sale = Sale::query()->whereKey($checkout['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale, '5.125');
        $input = $this->returnApprovalInput($resolution, '125000', '80000');
        $this->authenticateApiDevice($this->actor);
        $expected = ['source_received_qty' => '5.125', 'sale_received_qty' => '5.125', 'sale_remaining_returnable_qty' => '4.875'];
        $before = $this->httpDigests();
        $url = '/api/v1/return-financial-resolutions/'.$resolution->id;
        $preview = $this->postJson($url.'/approval-preview', $this->routeBody($input, 'resolution_id'))->assertOk()
            ->assertJsonPath('data.quantities', $expected);
        $this->getJson($url)->assertOk()->assertJsonPath('data.quantities', $expected);
        foreach (['source_manifest', 'stock_fingerprint', 'return_lines', 'sale_item_id', 'lot_id'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($preview->json(), JSON_THROW_ON_ERROR));
        }
        $this->assertSame($before, $this->httpDigests());
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(ReviewForm::class, ['resolution' => $resolution->id])->assertSee('Còn có thể nhận trả 4.875 kg');
        foreach (['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount',
            'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note'] as $field) {
            $form->set('form.'.$field, $input[$field]);
        }
        $form->call('review')->assertSet('preview.quantities', $expected)->assertSee('Chứng từ này đã nhận lại 5.125 kg');
        $this->assertCommandResultSame($before, $this->httpDigests());
    }

    public function test_later_real_return_changes_pending_preview_but_does_not_rewrite_approved_quantity_prefix(): void
    {
        $this->prepareCheckout();
        $sale = Sale::query()->whereKey($this->checkout()['document_id'])->firstOrFail();
        $first = $this->receiveReturn($sale);
        $this->approveReturn($this->returnApprovalInput($first));
        $manifest = $first->fresh()->approval_manifest;
        $second = $this->receiveReturn($sale, '2', 'quantity-second-return');
        $this->authenticateApiDevice($this->actor);
        $before = $this->httpDigests();
        $firstQuantities = ['source_received_qty' => '5.000', 'sale_received_qty' => '5.000', 'sale_remaining_returnable_qty' => '5.000'];
        $secondQuantities = ['source_received_qty' => '2.000', 'sale_received_qty' => '7.000', 'sale_remaining_returnable_qty' => '3.000'];
        $this->getJson('/api/v1/return-financial-resolutions/'.$first->id)->assertOk()->assertJsonPath('data.quantities', $firstQuantities);
        $body = $this->routeBody($this->returnApprovalInput($second, '50000', '30000', '125000', '75000'), 'resolution_id');
        $this->postJson('/api/v1/return-financial-resolutions/'.$second->id.'/approval-preview', $body)->assertOk()
            ->assertJsonPath('data.quantities', $secondQuantities);
        $this->getJson('/api/v1/return-financial-resolutions/'.$second->id)->assertOk()->assertJsonPath('data.quantities', $secondQuantities);
        $this->assertCommandResultSame($manifest, $first->fresh()->approval_manifest);
        $this->assertSame($before, $this->httpDigests());
        $this->actingAs($this->actor, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $page = $this->get('/crm/return-financial-resolutions/'.$first->id)->assertOk()->assertSee('Khối lượng tại thời điểm duyệt');
        $node = $this->node($page->getContent(), 'return-resolution-quantity-sale_remaining_returnable_qty');
        $this->assertSame('5.000 kg', trim($node->textContent));
    }

    public function test_selected_evidence_and_exact_creator_approver_cashier_are_traceable_and_current_permissions_redact_whole_sensitive_lists(): void
    {
        $this->prepareCheckout();
        $creator = $this->actor;
        $checkout = $this->checkout();
        $receipt = PaymentReceipt::query()->whereKey($checkout['receipt_id'])->firstOrFail();
        $sale = Sale::query()->whereKey($checkout['document_id'])->firstOrFail();
        $resolution = $this->receiveReturn($sale);
        $approver = $this->refundActor(['payments.view', 'customers.view', 'sales.view', 'refund.approve']);
        $approver->update(['name' => 'Người duyệt tài chính chính xác']);
        $this->actor = $approver;
        $result = $this->approveReturn([...$this->returnApprovalInput($resolution), 'evidence_receipt_ids' => [$receipt->id]]);
        $payer = $this->refundActor(['payments.view', 'customers.view', 'sales.view', 'refund.pay']);
        $payer->update(['name' => 'Thu ngân thực giao chính xác']);
        $this->actor = $payer;
        $obligation = RefundObligation::query()->whereKey($result['refund_obligation_id'])->firstOrFail();
        $intent = $this->createIntent($obligation);
        $payout = app(PostRefundPayout::class)->handle($payer, 'quantity-actor-payout', $this->confirmationInput($intent));
        $this->actingAs($creator, 'web')->withSession(['crm.site_id' => $this->site->id]);
        $before = $this->rowDigests();
        $resolutionPage = $this->get('/crm/return-financial-resolutions/'.$resolution->id)->assertOk()->getContent();
        $this->assertStringContainsString($creator->name, $this->node($resolutionPage, 'resolution-creator')->textContent);
        $this->assertStringContainsString($approver->name, $this->node($resolutionPage, 'resolution-approver')->textContent);
        $evidence = $this->node($resolutionPage, 'return-evidence-receipt-'.$receipt->id);
        $this->assertStringContainsString($receipt->code, $evidence->textContent);
        $this->assertStringContainsString('phiên bản đối chiếu 1', $evidence->textContent);
        $this->assertSame(route('crm.payment-receipts.show', $receipt->id), $evidence->getElementsByTagName('a')->item(0)?->getAttribute('href'));
        $history = $this->get('/crm/refund-obligations/'.$obligation->id)->assertOk()->getContent();
        $this->assertStringContainsString($approver->name, $this->node($history, 'refund-obligation-approver')->textContent);
        $this->assertStringContainsString($payer->name, $this->node($history, 'refund-intent-cashier-'.$intent->id)->textContent);
        $this->assertStringContainsString($payer->name, $this->node($history, 'refund-payout-cashier-'.$payout['document_id'])->textContent);
        $detail = $this->get('/crm/refund-payouts/'.$intent->id)->assertOk()->getContent();
        $this->assertStringContainsString($payer->name, $this->node($detail, 'refund-actual-cashier')->textContent);
        $this->assertSame($before, $this->rowDigests());
        $this->authenticateApiDevice($approver);
        $url = '/api/v1/return-financial-resolutions/'.$resolution->id;
        $beforeHttp = $this->httpDigests();
        $this->getJson($url)->assertOk()->assertJsonPath('data.evidence_receipts.0', ['receipt_id' => $receipt->id,
            'code' => $receipt->code, 'receipt_kind' => 'CHECKOUT', 'source_version' => 1]);
        $approver->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', ['customers.view', 'sales.view'])->pluck('id'));
        $body = $this->getJson($url)->assertOk()->assertJsonMissingPath('data.quantities')->assertJsonMissingPath('data.evidence_receipts')->json('data');
        foreach (['source_manifest', 'approval_manifest', 'stock_fingerprint'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $this->assertStringNotContainsString($receipt->id, json_encode($body, JSON_THROW_ON_ERROR));
        // The deliberate permission withdrawal is the only database change between the HTTP observations.
        unset($beforeHttp['role_permission']);
        $afterHttp = $this->httpDigests();
        unset($afterHttp['role_permission']);
        $this->assertSame($beforeHttp, $afterHttp);
        $this->assertArrayNotHasKey('quantities', app(RefundQuery::class)->resolution($approver, $resolution->id));
    }

    private function node(string|false $html, string $dusk): DOMElement
    {
        $this->assertIsString($html);
        $this->assertMatchesRegularExpression('/\\A[a-z0-9_-]+\\z/D', $dusk);
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $this->assertTrue($document->loadHTML('<?xml encoding="UTF-8">'.$html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $nodes = (new DOMXPath($document))->query('//*[@dusk="'.$dusk.'"]');
        $this->assertNotFalse($nodes);
        $this->assertCount(1, $nodes);
        $node = $nodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $node);

        return $node;
    }
}

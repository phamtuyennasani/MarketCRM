<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\PaymentReceipt;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payments\Cash\CashTestCase;

final class CashCounterIndependenceTest extends CashTestCase
{
    public function test_checkout_does_not_equate_cash_version_with_event_sequence(): void
    {
        $this->active();
        $session = $this->openCash();
        $this->assertSame('1', $session->last_sequence);
        $this->assertSame(1, $session->version);
        DB::transaction(function () use ($session): void {
            Site::query()->whereKey($session->site_id)->lockForUpdate()->firstOrFail();
            Shift::query()->whereKey($session->shift_id)->lockForUpdate()->firstOrFail();
            $locked = CashSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            // Only a version fixture: this does not simulate or certify a B17 count workflow.
            $locked->fill(['version' => 17])->save();
        });
        $session->refresh();
        $this->assertSame('1', $session->last_sequence);
        $this->assertSame('0', $session->posted_balance);
        $this->assertSame(1, CashEvent::query()->where('cash_session_id', $session->id)->count());

        $input = [...$this->input('1', '1000'), 'expected_shift_id' => $session->shift_id, 'amount_tendered' => '1000'];
        $preview = app(PreviewSale::class)->handle($this->actor, $input);
        $result = app(PostSale::class)->handle($this->actor, 'checkout-counter-independent', [...$input, 'preview_token' => $preview['preview_token']]);

        $snapshot = SaleSettlementSnapshot::query()->where('sale_id', $result['document_id'])->sole();
        $receipt = PaymentReceipt::query()->where('sale_id', $result['document_id'])->sole();
        $event = CashEvent::query()->where('payment_receipt_id', $receipt->id)->sole();
        $session->refresh();
        $this->assertSame(17, $snapshot->cash_session_version_before);
        $this->assertSame(18, $snapshot->cash_session_version_after);
        $this->assertSame(18, $session->version);
        $this->assertSame('2', $event->sequence);
        $this->assertSame('2', $session->last_sequence);
        $this->assertSame('1000', $session->posted_balance);
        $this->assertNotSame((string) $snapshot->cash_session_version_after, $event->sequence);
        $this->assertSame('1000', app(PaymentSourceProof::class)->receipt($receipt, 'POSTED')['amount']);
        $this->assertSame($snapshot->id, app(PaymentSourceProof::class)->settlement($snapshot, 'POSTED')['source']->id);
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }
}

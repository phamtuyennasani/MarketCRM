<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Livewire\CashSessions\Show;
use App\Livewire\DebtCollections\Form as CollectionForm;
use App\Livewire\PaymentReceipts\Index as ReceiptIndex;
use App\Livewire\PaymentReceipts\Show as ReceiptShow;
use App\Livewire\Sales\Create as SaleForm;
use App\Models\CashEvent;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\ReceiptComponent;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\RequestInProgress;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** Backend component assertions only; these are not native-browser/viewport evidence. */
final class UiTest extends CheckoutApiTestCase
{
    public function test_review_posts_one_collection_and_links_immutable_receipt_pages_without_cash_aggregate(): void
    {
        $this->prepareCashCheckout();
        $before = $this->paymentWrites();
        $form = $this->reviewedCollection();
        $form->assertSet('preview.debt_before', '1000000')->assertSet('preview.debt_after', '500000')
            ->assertSee('Kiểm tra trước khi ghi sổ');
        $this->assertSame($before, $this->paymentWrites());
        $form->call('post')->assertHasNoErrors()->assertSet('pending', false)->assertSee('Đã ghi nhận thành công');
        $receipt = PaymentReceipt::query()->where('kind', 'DEBT_COLLECTION')->sole();
        $form->assertSet('result.document_id', $receipt->id)->assertSeeHtml(route('crm.payment-receipts.show', $receipt->id));
        $this->assertNoCashAggregate($form->get('result'));
        $this->assertSame(1, $this->paymentWrites()['receipts']);
        $this->assertSame(1, $this->paymentWrites()['cash_events']);
        $this->assertSame(1, $this->paymentWrites()['debt_entries']);
        $beforeRead = $this->ledgerRows();
        Livewire::test(ReceiptIndex::class)->assertSee($receipt->code);
        Livewire::test(ReceiptShow::class, ['receipt' => $receipt->id])->assertSee('Thu nợ riêng')->assertSee('Trả nợ cộng dồn tại điểm');
        $this->assertSame($beforeRead, $this->ledgerRows());
    }

    public function test_zero_collection_preview_has_no_confirmation_key_or_source(): void
    {
        $this->prepareCashCheckout();
        $before = $this->ledgerRows();
        $form = $this->reviewedCollection('0');
        $form->assertSet('preview.status', 'NO_COLLECTION')->assertSet('preview.can_post', false)
            ->assertSet('preview.preview_token', null)->assertSet('requestKey', '')->assertSet('confirmedInput', [])
            ->assertSee('Không có khoản cần thu')->assertDontSee('Kiểm tra trước khi ghi sổ');
        $form->call('post')->assertStatus(422);
        $this->assertSame($before, $this->ledgerRows());
    }

    public function test_lookup_of_committed_collection_clears_old_amount_and_preview_without_a_second_receipt(): void
    {
        $this->prepareCashCheckout();
        $form = $this->reviewedCollection();
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $result = app(CollectDebt::class)->handle($this->actor, $key, $input);
        $before = $this->ledgerRows();
        $form->call('lookupResult')->assertSet('pending', false)->assertSet('result.document_id', $result['document_id'])
            ->assertSet('confirmedInput', [])->assertSet('preview', [])->assertSet('form.amount_tendered', '')
            ->assertSee('Đã ghi nhận thành công');
        $this->assertSame($before, $this->ledgerRows());
        $this->assertSame(1, $this->paymentWrites()['receipts']);
    }

    public function test_cash_history_names_customer_receipt_and_collection_review_identifies_customer(): void
    {
        $this->prepareCashCheckout();
        $form = $this->reviewedCollection();
        $form->assertSee('Thu nợ của')->assertSee($this->customer->code)->assertSee($this->customer->name);
        $form->call('post')->assertHasNoErrors();
        Livewire::test(Show::class, ['session' => $this->checkoutCash->id])
            ->assertSee('Thu tiền khách');
    }

    public function test_lost_committed_response_survives_read_revocation_and_replays_with_write_revoked_once(): void
    {
        $this->prepareCashCheckout();
        $collector = $this->paymentActor(['payments.view', 'payments.receive', 'customers.view']);
        $role = $collector->roles()->sole();
        $read = Permission::query()->where('code', 'payments.view')->sole();
        $write = Permission::query()->where('code', 'payments.receive')->sole();
        $real = app(CollectDebt::class);
        $probe = new CollectionResponseProbe($real, 'AFTER');
        app()->instance(CollectDebt::class, $probe);
        try {
            $form = $this->reviewedCollection(actor: $collector);
            $key = $form->get('requestKey');
            $input = $form->get('confirmedInput');
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $receipt = PaymentReceipt::query()->where('posted_by', $collector->id)->sole();
            $this->assertSame(0, DB::transactionLevel());
            $this->assertTrue(DB::connection('mysql_report')->table('payment_receipts')->where('id', $receipt->id)->exists());
            $beforeReplay = $this->ledgerRows();
            $clientSnapshot = $form->snapshot;
            $role->permissions()->detach($read->id);
            $form->call('post')->assertForbidden();
            $this->assertSame(1, $probe->calls);
            // The test helper discards snapshots on HTTP errors. A browser retains the last signed server snapshot.
            $form->snapshot = $clientSnapshot;
            $role->permissions()->attach($read->id);
            $role->permissions()->detach($write->id);
            $form->call('post')->assertSet('pending', false)->assertSet('result.document_id', $receipt->id)->assertSet('requestKey', $key);
            $this->assertSame([$key, $key], $probe->keys);
            $this->assertSame([$input, $input], $probe->inputs);
            $this->assertSame($beforeReplay, $this->ledgerRows());
            $this->assertNoCashAggregate($form->get('result'));
        } finally {
            app()->instance(CollectDebt::class, $real);
        }
    }

    public function test_pending_work_site_switch_only_looks_up_old_key_and_keeps_404_input_without_writing(): void
    {
        $this->prepareCashCheckout();
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $realAction = app(CollectDebt::class);
        $realLookup = app(RequestResultLookup::class);
        $action = new CollectionResponseProbe($realAction, 'BEFORE');
        $lookup = new CollectionLookupProbe($realLookup);
        app()->instance(CollectDebt::class, $action);
        app()->instance(RequestResultLookup::class, $lookup);
        try {
            $form = $this->reviewedCollection();
            $key = $form->get('requestKey');
            $input = $form->get('confirmedInput');
            $fields = $form->get('form');
            $before = $this->ledgerRows();
            $form->call('post')->assertSet('pending', true);
            session(['crm.site_id' => $other->id]);
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)
                ->assertSet('confirmedInput', $input)->assertSet('form', $fields)->assertSee('Chưa có kết quả xác định');
            $this->assertSame(1, $action->calls);
            $this->assertSame([['operation' => CollectDebt::OPERATION, 'request_key' => $key, 'site_id' => $this->site->id]], $lookup->inputs);
            $this->assertSame($before, $this->ledgerRows());
            $form->call('cancelReview')->assertStatus(409);
            $this->assertSame($before, $this->ledgerRows());
        } finally {
            app()->instance(CollectDebt::class, $realAction);
            app()->instance(RequestResultLookup::class, $realLookup);
        }
    }

    public function test_new_write_revocation_keeps_confirmed_request_and_granted_retry_posts_same_key_once(): void
    {
        $this->prepareCashCheckout();
        $collector = $this->paymentActor(['payments.view', 'payments.receive', 'customers.view']);
        $role = $collector->roles()->sole();
        $write = Permission::query()->where('code', 'payments.receive')->sole();
        $real = app(CollectDebt::class);
        $probe = new CollectionResponseProbe($real, 'NONE');
        app()->instance(CollectDebt::class, $probe);
        try {
            $form = $this->reviewedCollection(actor: $collector);
            $key = $form->get('requestKey');
            $input = $form->get('confirmedInput');
            $before = $this->paymentWrites();
            $role->permissions()->detach($write->id);
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $this->assertSame($before, $this->paymentWrites());
            $this->assertFalse(RequestResult::query()->where('operation', CollectDebt::OPERATION)->where('request_key', $key)->exists());
            $role->permissions()->attach($write->id);
            $form->call('post')->assertSet('pending', false)->assertHasNoErrors();
            $this->assertSame([$key, $key], $probe->keys);
            $this->assertSame([$input, $input], $probe->inputs);
            $this->assertSame(1, $this->paymentWrites()['receipts']);
            $this->assertSame(1, $this->paymentWrites()['cash_events']);
            $this->assertSame(1, $this->paymentWrites()['debt_entries']);
        } finally {
            app()->instance(CollectDebt::class, $real);
        }
    }

    public function test_stale_collection_keeps_customer_money_and_requires_explicit_new_review(): void
    {
        $this->prepareCashCheckout();
        $form = $this->reviewedCollection();
        $key = $form->get('requestKey');
        $this->collectDirect('100000', 'ui-other-collection');
        $before = $this->ledgerRows();
        $form->call('post')->assertSet('pending', false)->assertSet('confirmedInput', [])
            ->assertSet('form.customer_id', $this->customer->id)->assertSet('form.amount_tendered', '500000')
            ->assertDontSee('Kiểm tra trước khi ghi sổ');
        $this->assertNotSame('', $form->get('failure'));
        $this->assertSame($before, $this->ledgerRows());
        $form->call('review')->assertHasNoErrors()->assertSet('preview.debt_before', '900000');
        $this->assertNotSame($key, $form->get('requestKey'));
        $form->call('post')->assertSet('pending', false)->assertHasNoErrors();
        $this->assertSame('400000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertSame(2, $this->paymentWrites()['receipts']);
    }

    public function test_wholesale_selection_and_stale_sale_keep_cart_money_until_explicit_repreview(): void
    {
        $this->prepareCashCheckout();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(SaleForm::class)->set('form.customer_id', $this->customer->id)
            ->assertSet('form.sale_kind', 'WHOLESALE')->set('form.groups.0.product_id', $this->product->id)
            ->set('form.groups.0.total_qty', '10')->set('form.groups.0.unit_price', '40000')->set('form.amount_tendered', '250000')
            ->call('viewAllocation')->assertHasNoErrors()->assertSet('preview.settlement.paid_at_checkout', '250000');
        $cart = $form->get('form.groups');
        $key = $form->get('requestKey');
        $this->collectDirect('100000', 'ui-sale-other-collection');
        $before = $this->ledgerRows();
        $form->call('postSale')->assertSet('pending', false)->assertSet('needsReview', true)
            ->assertSet('form.customer_id', $this->customer->id)->assertSet('form.amount_tendered', '250000')->assertSet('form.groups', $cart);
        $this->assertSame($before, $this->ledgerRows());
        $clientSnapshot = $form->snapshot;
        $form->call('postSale')->assertStatus(409);
        $this->assertSame($before, $this->ledgerRows());
        // Restore the unchanged signed payload after the helper's non-OK response, without editing locked state.
        $form->snapshot = $clientSnapshot;
        $form->call('viewAllocation')->assertHasNoErrors()->assertSet('needsReview', false)->assertSet('preview.settlement.debt_before', '900000');
        $this->assertNotSame($key, $form->get('requestKey'));
        $form->call('postSale')->assertHasNoErrors();
        $sale = Sale::query()->sole();
        $form->assertRedirect(route('crm.sales.show', ['sale' => $sale->id]));
        $snapshot = SaleSettlementSnapshot::query()->where('sale_id', $sale->id)->sole();
        $this->assertSame('250000', $snapshot->paid_at_checkout);
        $this->assertSame('150000', $snapshot->debt_added_at_checkout);
        $this->assertSame('1050000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
    }

    public function test_real_key_conflict_keeps_pending_key_and_payload_instead_of_creating_another_collection(): void
    {
        $this->prepareCashCheckout();
        $form = $this->reviewedCollection();
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $this->collectDirect('100000', $key);
        $before = $this->ledgerRows();
        $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
        $this->assertSame($before, $this->ledgerRows());
        $form->call('review')->assertStatus(409);
        $this->assertSame($before, $this->ledgerRows());
        $this->assertSame(1, $this->paymentWrites()['receipts']);
    }

    private function reviewedCollection(string $amount = '500000', ?User $actor = null): Testable
    {
        $this->actingAs($actor ?? $this->actor)->withSession(['crm.site_id' => $this->site->id]);

        return Livewire::test(CollectionForm::class)->set('form.customer_id', $this->customer->id)
            ->set('form.amount_tendered', $amount)->call('review')->assertHasNoErrors();
    }

    private function collectDirect(string $amount, string $key): void
    {
        $input = $this->collectionInput($amount);
        $preview = app(PreviewDebtCollection::class)->handle($this->actor, $input);
        app(CollectDebt::class)->handle($this->actor, $key, [...$input, 'preview_token' => $preview['preview_token']]);
    }

    /** @return array<string,int> */
    private function paymentWrites(): array
    {
        return ['receipts' => PaymentReceipt::query()->count(), 'components' => ReceiptComponent::query()->count(),
            'cash_events' => CashEvent::query()->where('event_type', 'CUSTOMER_RECEIPT')->count(),
            'debt_entries' => ReceivableEntry::query()->where('source_type', 'PAYMENT_RECEIPT')->count(),
            'settlements' => SaleSettlementSnapshot::query()->count(), 'sales' => Sale::query()->count()];
    }

    /** @return array<string,array{count:int,sha256:string}> */
    private function ledgerRows(): array
    {
        return $this->rowHashes(['payment_receipts', 'receipt_components', 'sale_settlement_snapshots', 'receivable_entries',
            'customer_site_accounts', 'cash_events', 'cash_sessions', 'sales', 'sale_groups', 'sale_items',
            'stock_events', 'stock_movements', 'stock_balances', 'request_results', 'audit_logs']);
    }
}

/** Executes the real action; a one-time response loss happens strictly before or after that call. */
final class CollectionResponseProbe
{
    public int $calls = 0;

    /** @var list<string> */
    public array $keys = [];

    /** @var list<array<string,mixed>> */
    public array $inputs = [];

    private bool $loseOnce;

    public function __construct(private CollectDebt $real, private string $mode)
    {
        $this->loseOnce = $mode !== 'NONE';
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        $this->calls++;
        $this->keys[] = $key;
        $this->inputs[] = $input;
        if ($this->loseOnce && $this->mode === 'BEFORE') {
            $this->loseOnce = false;
            throw new RequestInProgress(CollectDebt::OPERATION, $key);
        }
        $result = $this->real->handle($actor, $key, $input);
        if ($this->loseOnce && $this->mode === 'AFTER') {
            $this->loseOnce = false;
            throw new RequestInProgress(CollectDebt::OPERATION, $key);
        }

        return $result;
    }
}

final class CollectionLookupProbe
{
    /** @var list<array<string,mixed>> */
    public array $inputs = [];

    public function __construct(private RequestResultLookup $real) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $this->inputs[] = $input;

        return $this->real->handle($actor, $input);
    }
}

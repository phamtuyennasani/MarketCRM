<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Livewire\CashCounts\Form as CountForm;
use App\Livewire\CashFundMovements\CreateForm;
use App\Livewire\CashFundMovements\DecisionForm;
use App\Livewire\CashHandovers\LineForm;
use App\Models\CashFundMovement;
use App\Models\Permission;
use App\Models\User;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Livewire\Livewire;
use RuntimeException;

final class UiTest extends CashCloseApiTestCase
{
    public function test_count_pages_render_and_real_livewire_count_transitions_preserve_difference_without_posting_cash(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->beginCashCount();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        foreach (['/crm/cash-counts', '/crm/cash-counts/'.$count->id, '/crm/cash-counts/'.$count->id.'/save',
            '/crm/shifts/'.$this->shift.'/cash-count'] as $url) {
            $before = $this->rowDigests();
            $this->followingRedirects()->get($url)->assertOk();
            $this->assertSame($before, $this->rowDigests());
        }
        $wallet = $this->rowDigests(['cash_events', 'cash_sessions']);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'save'])
            ->set('form.counted_amount', '490000')->set('form.reason', 'Đã đếm thiếu10000; lưu đúng sự việc.')
            ->call('review')->assertSet('preview.counted_amount', '490000')->call('post')->assertSet('pending', false);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'submit'])->call('review')->call('post')->assertSet('pending', false);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'approve'])->call('review')->call('post')->assertSet('pending', false);
        $this->assertSame(['APPROVED', '-10000'], [$count->fresh()->status, $count->fresh()->difference_amount]);
        $this->assertSame($wallet, $this->rowDigests(array_keys($wallet)));
        $this->get('/crm/cash-counts/'.$count->id)->assertOk()->assertSee('Các thành phần đã khóa')->assertSee('490.000 đ');
    }

    public function test_receiver_pages_and_livewire_partial_receipt_use_self_confirmation_without_full_wallet(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver, '400000');
        $this->actingAs($receiver)->withSession(['crm.site_id' => $this->site->id]);
        foreach (['/crm/cash-handovers', '/crm/cash-handovers/'.$handover->id, '/crm/cash-handover-lines/'.$line->id.'/receive'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk()->assertDontSee('500000');
            $this->assertSame($before, $this->rowDigests());
        }
        Livewire::test(LineForm::class, ['line' => $line->id, 'decision' => 'receive'])
            ->assertSee($receiver->name)->assertSee($this->actor->name)
            ->set('form.actual_amount', '300000')->set('form.evidence_note', 'Tôi đã đếm và nhận đúng300000 đồng.')
            ->call('review')->assertSet('preview.amount', '300000')->call('post')->assertSet('pending', false);
        $this->assertSame('100000', $line->fresh()->outstanding_amount);
        $this->get('/crm/cash-handovers/'.$handover->id)->assertOk()->assertSee('Chưa sử dụng')->assertSee('300.000 đ')->assertSee($receiver->name);
    }

    public function test_lost_committed_remittance_response_keeps_same_key_and_lookup_after_write_revocation(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $giver = $this->cashActor(['cash.view', 'cash.remit']);
        $receiver = $this->cashActor(['cash.remit']);
        $this->actingAs($giver)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(CreateForm::class, ['session' => $this->checkoutSession->id])
            ->set('form.recipient_id', $receiver->id)->set('form.amount', '100000')->set('form.reason', 'Đã đối chiếu lần nộp quỹ thực tế.')
            ->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(CreateCashFundMovement::class);
        app()->instance(CreateCashFundMovement::class, new MovementResponseLoss($real));
        try {
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $movement = CashFundMovement::query()->sole();
            $giver->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'cash.remit')->sole()->id);
            $before = $this->rowDigests();
            $form->call('lookupResult')->assertSet('pending', false)->assertSet('result.document_id', $movement->id)
                ->assertSet('requestKey', $key)->assertSet('confirmedInput', []);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('cash_fund_movements', 1);
            $this->assertSame('500000', $this->checkoutSession->fresh()->posted_balance);
        } finally {
            app()->instance(CreateCashFundMovement::class, $real);
        }
    }

    public function test_full_handover_command_pages_render_current_proven_facts_without_writes(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        foreach (['/crm/cash-counts/'.$handover->source_cash_count_id.'/handover/create',
            '/crm/cash-handovers/'.$handover->id.'/save', '/crm/cash-handovers/'.$handover->id.'/send',
            '/crm/cash-handover-lines/'.$line->id.'/dispute', '/crm/cash-handover-lines/'.$line->id.'/resolve',
            '/crm/cash-handover-lines/'.$line->id.'/release', '/crm/stock-counts/'.$handover->cashCount->stock_count_id] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk();
            $this->assertSame($before, $this->rowDigests());
        }
    }

    public function test_remittance_detail_and_confirmation_pages_render_for_receiver_without_wallet_access(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $receiver = $this->cashActor(['cash.remit']);
        $input = ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->checkoutSession->id,
            'expected_shift_id' => $this->shift, 'expected_cash_version' => $this->checkoutSession->fresh()->version,
            'recipient_id' => $receiver->id, 'amount' => '200000', 'reason' => 'Nộp quản lý số tiền đã kiểm đếm.'];
        $token = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        $created = app(CreateCashFundMovement::class)->handle($this->actor, 'ui-remittance-pages', [...$input, 'preview_token' => $token]);
        $this->actingAs($receiver)->withSession(['crm.site_id' => $this->site->id]);
        foreach (['/crm/cash-fund-movements', '/crm/cash-fund-movements/'.$created['document_id'],
            '/crm/cash-fund-movements/'.$created['document_id'].'/confirm', '/crm/cash-fund-movements/'.$created['document_id'].'/cancel'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk()->assertDontSee('500000');
            $this->assertSame($before, $this->rowDigests());
        }
        foreach (['confirm', 'cancel'] as $decision) {
            $page = Livewire::test(DecisionForm::class, ['movement' => $created['document_id'], 'decision' => $decision]);
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $this->assertTrue($document->loadHTML('<?xml encoding="UTF-8">'.$page->html()));
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new DOMXPath($document);
            foreach (['giver' => $this->actor, 'recipient' => $receiver] as $role => $person) {
                $nodes = $xpath->query('//*[@dusk="cash-remittance-decision-'.$role.'"]');
                $this->assertNotFalse($nodes);
                $this->assertSame(1, $nodes->length);
                $node = $nodes->item(0);
                if (! $node instanceof DOMElement) {
                    $this->fail('Expected one role-labelled HTML element.');
                }
                $this->assertStringContainsString($person->name, $node->textContent);
                $this->assertStringContainsString($person->id, $node->textContent);
            }
        }
    }

    public function test_responsibility_form_allows_current_resolver_to_select_assigned_staff_without_granting_them_cash_permissions(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [, $line] = $this->sentHandover($receiver);
        $resolver = $this->cashActor(['cash.view', 'cash.handover.resolve']);
        $responsible = $this->cashActor([]);
        $this->actingAs($resolver)->withSession(['crm.site_id' => $this->site->id]);
        $cashBefore = $this->rowDigests(['cash_events', 'cash_sessions', 'cash_sources']);
        Livewire::test(LineForm::class, ['line' => $line->id, 'decision' => 'resolve'])->assertSee($responsible->name)
            ->set('form.amount', '500000')->set('form.responsible_user_id', $responsible->id)
            ->set('form.reason', 'Đã xác minh trách nhiệm phần chưa giao của nhân sự tại điểm.')
            ->set('form.evidence_note', 'Biên bản trách nhiệm đã đối chiếu cả hai bên.')
            ->call('review')->assertSet('preview.amount', '500000')->call('post')->assertSet('pending', false)
            ->assertSet('result.status', 'RESOLVED_WITH_DISCREPANCY');
        $this->assertSame(['0', '500000', '0'], [$line->fresh()->accepted_amount, $line->fresh()->documented_amount, $line->fresh()->outstanding_amount]);
        $this->assertSame($cashBefore, $this->rowDigests(array_keys($cashBefore)));
        $this->assertSame(0, $responsible->roles()->sole()->permissions()->count());
    }

    public function test_recipient_without_cash_view_resolves_lost_real_confirmation_by_original_key_without_wallet_data(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $receiver = $this->cashActor(['cash.remit']);
        $input = ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->checkoutSession->id,
            'expected_shift_id' => $this->shift, 'expected_cash_version' => $this->checkoutSession->fresh()->version,
            'recipient_id' => $receiver->id, 'amount' => '200000', 'reason' => 'Đã đối chiếu khoản giao quản lý.'];
        $token = app(PreviewCashFundMovement::class)->handle($this->actor, $input)['preview_token'];
        $created = app(CreateCashFundMovement::class)->handle($this->actor, 'ui-recipient-lookup-create', [...$input, 'preview_token' => $token]);
        $this->actingAs($receiver)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(DecisionForm::class, ['movement' => $created['document_id'], 'decision' => 'confirm'])
            ->set('form.actual_amount', '150000')->set('form.remainder_not_delivered', true)
            ->set('form.reason', 'Tôi đã thực nhận150000, xác minh50000 còn lại chưa giao.')->call('review');
        $key = $form->get('requestKey');
        $confirmed = $form->get('confirmedInput');
        $real = app(ConfirmCashFundMovement::class);
        app()->instance(ConfirmCashFundMovement::class, new MovementConfirmationResponseLoss($real));
        try {
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $confirmed);
            $this->assertSame('350000', $this->checkoutSession->fresh()->posted_balance);
            $before = $this->rowDigests();
            $form->call('lookupResult')->assertSet('pending', false)->assertSet('requestKey', $key)
                ->assertSet('result.document_id', $created['document_id'])->assertSet('result.actual_amount', '150000');
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('cash_fund_movements', 1);
            $this->assertSame(['cash.remit'], $receiver->roles()->sole()->permissions()->pluck('code')->all());
            foreach (['posted_balance', 'cash_balance_before', 'cash_balance_after', 'cash_version_before', 'source_manifest'] as $private) {
                $this->assertArrayNotHasKey($private, $form->get('result'));
            }
        } finally {
            app()->instance(ConfirmCashFundMovement::class, $real);
        }
    }
}

/** Transport loss occurs after the real command commits, without a fake outer transaction. */
final class MovementResponseLoss
{
    public function __construct(private CreateCashFundMovement $real) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        $this->real->handle($actor, $key, $input);
        throw new RuntimeException('Lost actual committed remittance response.');
    }
}

/** Receiver-only lookup must work after the real cash event committed. */
final class MovementConfirmationResponseLoss
{
    public function __construct(private ConfirmCashFundMovement $real) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        $this->real->handle($actor, $key, $input);
        throw new RuntimeException('Lost actual receiver-confirmed remittance response.');
    }
}

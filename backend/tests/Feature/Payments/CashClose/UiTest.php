<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Livewire\CashCounts\Form as CountForm;
use App\Livewire\CashFundMovements\CreateForm;
use App\Livewire\CashFundMovements\DecisionForm;
use App\Livewire\CashHandovers\LineForm;
use App\Models\User;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Livewire\Livewire;
use RuntimeException;

final class UiTest extends CashCloseApiTestCase
{
    public function test_count_history_and_office_approval_preserve_recorded_difference_without_posting_cash(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->beginCashCount();
        app(SaveCashCount::class)->handle($this->actor, 'ui-field-count-save', ['cash_count_id' => $count->id,
            'expected_version' => $count->version, 'counted_amount' => '490000', 'reason' => 'Đã đếm thiếu10000; lưu đúng sự việc.']);
        app(SubmitCashCount::class)->handle($this->actor, 'ui-field-count-submit', ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        $this->actingAs($this->actor);
        foreach (['/crm/cash-counts', '/crm/cash-counts/'.$count->id] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertOk();
            $this->assertSame($before, $this->rowDigests());
        }
        $before = $this->rowDigests();
        $this->followingRedirects()->get('/crm/shifts/'.$this->shift.'/cash-count')->assertOk();
        $this->assertSame($before, $this->rowDigests());
        foreach (['/crm/cash-counts/'.$count->id.'/save', '/crm/cash-counts/'.$count->id.'/submit'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertForbidden();
            $this->assertSame($before, $this->rowDigests());
        }
        $wallet = $this->rowDigests(['cash_events', 'cash_sessions']);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'return'])->set('form.reason', 'Đối chiếu lại bằng chứng số đếm.')
            ->call('review')->assertHasNoErrors()->call('post')->assertSet('pending', false);
        $this->assertSame('DRAFT', $count->fresh()->status);
        app(SubmitCashCount::class)->handle($this->actor, 'ui-field-count-resubmit', ['cash_count_id' => $count->id, 'expected_version' => $count->fresh()->version]);
        Livewire::test(CountForm::class, ['count' => $count->id, 'decision' => 'approve'])->call('review')->assertHasNoErrors()
            ->assertSet('preview.counted_amount', '490000')->call('post')->assertSet('pending', false);
        $this->assertSame(['APPROVED', '-10000'], [$count->fresh()->status, $count->fresh()->difference_amount]);
        $this->assertSame($wallet, $this->rowDigests(array_keys($wallet)));
        $this->get('/crm/cash-counts/'.$count->id)->assertOk()->assertSee('Các thành phần đã khóa')->assertSee('490.000 đ');
    }

    public function test_receiver_can_read_handover_history_but_cannot_record_a_physical_receipt_on_crm(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver, '400000');
        $this->actingAs($receiver);
        $before = $this->rowDigests();
        foreach (['/crm/cash-handovers', '/crm/cash-handovers/'.$handover->id] as $url) {
            $this->get($url)->assertOk()->assertDontSee('500000');
        }
        $this->get('/crm/cash-handover-lines/'.$line->id.'/receive')->assertForbidden();
        Livewire::test(LineForm::class, ['line' => $line->id, 'decision' => 'receive'])->assertForbidden();
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('400000', $line->fresh()->outstanding_amount);
    }

    public function test_crm_cannot_create_a_physical_remittance_or_reserve_wallet_money(): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $this->actingAs($this->actor);
        $before = $this->rowDigests();
        $this->get('/crm/cash-sessions/'.$this->checkoutSession->id.'/fund-movements/create')->assertForbidden();
        Livewire::test(CreateForm::class, ['session' => $this->checkoutSession->id])->assertForbidden();
        $this->assertSame($before, $this->rowDigests());
        $this->assertDatabaseCount('cash_fund_movements', 0);
        $this->assertSame('500000', $this->checkoutSession->fresh()->posted_balance);
    }

    public function test_handover_field_command_urls_are_forbidden_while_resolution_and_stock_history_remain_readable(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver);
        $this->actingAs($this->actor);
        foreach (['/crm/cash-counts/'.$handover->source_cash_count_id.'/handover/create',
            '/crm/cash-handovers/'.$handover->id.'/save', '/crm/cash-handovers/'.$handover->id.'/send',
            '/crm/cash-handover-lines/'.$line->id.'/dispute', '/crm/cash-handover-lines/'.$line->id.'/release'] as $url) {
            $before = $this->rowDigests();
            $this->get($url)->assertForbidden();
            $this->assertSame($before, $this->rowDigests());
        }
        foreach (['/crm/cash-handover-lines/'.$line->id.'/resolve',
            '/crm/stock-counts/'.$handover->cashCount->stock_count_id] as $url) {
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
        $this->actingAs($receiver);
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
        $this->actingAs($resolver);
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
        $this->actingAs($receiver);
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

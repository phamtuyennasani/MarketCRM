<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Livewire\SettlementCorrections\DecisionForm;
use App\Livewire\SettlementCorrections\Form;
use App\Livewire\SettlementCorrections\Show;
use App\Models\Permission;
use App\Models\SettlementCorrection;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use Livewire\Livewire;

/** Real component/action fixtures; viewport/native input remains separate browser evidence. */
final class UiTest extends CorrectionsApiTestCase
{
    public function test_request_and_same_actor_approval_keep_original_and_effective_amounts_separate(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $before = $this->rowDigests();
        $form = Livewire::test(Form::class, ['receipt' => $receipt->id])->set('form.amount_tendered', '200000')
            ->set('form.reason', 'Phiếu đối chiếu xác nhận nhận 200000 ở lần cũ.')->call('review')
            ->assertHasNoErrors()->assertSet('preview.after.retained', '200000')->assertSee('Đối chiếu đề xuất');
        $this->assertSame($before, $this->rowDigests());
        $form->call('post')->assertSet('pending', false)->assertSet('result.status', 'PENDING_APPROVAL');
        $source = SettlementCorrection::query()->sole();
        $this->assertSame('700000', $this->account()->balance);
        Livewire::test(Show::class, ['correction' => $source->id])->assertSee('Đề xuất chưa thay đổi số liệu');
        Livewire::test(DecisionForm::class, ['correction' => $source->id, 'decision' => 'approve'])
            ->call('review')->assertHasNoErrors()->assertSet('preview.after.retained', '200000')
            ->call('post')->assertSet('result.status', 'POSTED')->assertSet('pending', false);
        $this->assertSame('800000', $this->account()->balance);
        Livewire::test(Show::class, ['correction' => $source->id])->assertSee('Phiên bản đã duyệt')->assertSee('300.000')->assertSee('200.000');
        $this->assertLedgersReconcile();
    }

    public function test_partial_customer_form_and_rejection_preserve_current_attribution_until_approval(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '1000000');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(Form::class, ['receipt' => $receipt->id])->set('form.kind', 'CUSTOMER')
            ->set('form.correct_customer_id', $this->correctCustomer?->id)->set('form.correction_amount', '100000')
            ->set('form.reason', 'Đối chiếu phân bổ 100000 cho khách đúng.')->call('review')->assertHasNoErrors()
            ->call('post')->assertSet('result.status', 'PENDING_APPROVAL');
        $source = SettlementCorrection::query()->sole();
        Livewire::test(DecisionForm::class, ['correction' => $source->id, 'decision' => 'reject'])
            ->set('form.reason', 'Chưa đủ căn cứ chuyển khách.')->call('review')->assertHasNoErrors()
            ->call('post')->assertSet('result.status', 'REJECTED');
        $this->assertSame('700000', $this->account()->balance);
        Livewire::test(Show::class, ['correction' => $source->id])->assertSee('Đã từ chối')->assertSee('Chưa đủ căn cứ chuyển khách.');

        $this->assertNotNull($this->correctCustomer);
        $wrongLabel = 'Khách '.$this->customer->code.' · '.$this->customer->name;
        $correctLabel = 'Khách '.$this->correctCustomer->code.' · '.$this->correctCustomer->name;
        Livewire::test(Form::class, ['receipt' => $receipt->id])->set('form.kind', 'CUSTOMER')
            ->set('form.correct_customer_id', $this->correctCustomer->id)->set('form.correction_amount', '300000')
            ->set('form.reason', 'Đối chiếu lại đầy đủ khoản thu cho khách đúng.')->call('review')->assertHasNoErrors()
            ->assertSeeHtml('<strong>'.e($wrongLabel).'</strong>')->assertSeeHtml('<strong>'.e($correctLabel).'</strong>')
            ->call('post')->assertSet('result.status', 'PENDING_APPROVAL');
        $full = SettlementCorrection::query()->where('status', 'PENDING_APPROVAL')->sole();
        Livewire::test(DecisionForm::class, ['correction' => $full->id, 'decision' => 'approve'])->call('review')->assertHasNoErrors()
            ->assertSeeHtml('<strong>'.e($wrongLabel).'</strong>')->assertSeeHtml('<strong>'.e($correctLabel).'</strong>')
            ->call('post')->assertSet('result.status', 'POSTED');
        // The restored customer's segment has disappeared; effect labels cannot come only from active attributions.
        $this->assertSame([$this->correctCustomer->id], array_values(array_unique(array_column($this->effectiveReceipt($receipt)->body['segments'], 'customer_id'))));
        $reader = $this->correctionActor(['payments.view', 'customers.view']);
        $this->actingAs($reader);
        $show = Livewire::test(Show::class, ['correction' => $full->id])
            ->assertSeeHtml('<strong>'.e($wrongLabel).'</strong>')->assertSeeHtml('<strong>'.e($correctLabel).'</strong>');
        $reader->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'customers.view')->sole()->id);
        $show->call('$refresh')->assertSee('Khách được đối soát (ẩn theo quyền)')
            ->assertDontSee($this->customer->name)->assertDontSee($this->correctCustomer->name)
            ->assertDontSee($this->customer->id)->assertDontSee($this->correctCustomer->id);
        $this->assertLedgersReconcile();
    }

    public function test_stale_confirmation_keeps_factual_inputs_but_discards_old_preview_until_explicit_review(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(Form::class, ['receipt' => $receipt->id])->set('form.amount_tendered', '200000')
            ->set('form.reason', 'Số thực nhận cần đối chiếu.')->call('review');
        $other = $this->createCorrection($this->correctionAmountInput($receipt, '250000'));
        $this->approveCorrection($other);
        $before = $this->rowDigests();
        $form->call('post')->assertSet('pending', false)->assertSet('confirmedInput', [])->assertSet('preview', [])
            ->assertSet('form.amount_tendered', '200000')->assertSet('form.reason', 'Số thực nhận cần đối chiếu.');
        $this->assertSame($before, $this->rowDigests());
        $form->call('refreshSource')->assertSet('expectedSourceVersion', 2)->assertSet('requestKey', '');
    }

    public function test_lookup_after_an_actual_committed_create_uses_original_key_even_after_write_revocation(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $actor = $this->correctionActor(['payments.view', 'payments.correct', 'customers.view']);
        $this->actingAs($actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(Form::class, ['receipt' => $receipt->id])->set('form.amount_tendered', '200000')
            ->set('form.reason', 'Phiếu đối chiếu số tiền.')->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(CreateSettlementCorrection::class);
        app()->instance(CreateSettlementCorrection::class, new CorrectionCreateResponseProbe($real, true));
        try {
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $source = SettlementCorrection::query()->sole();
            $actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'payments.correct')->sole()->id);
            $before = $this->rowDigests();
            $form->call('lookupResult')->assertSet('pending', false)->assertSet('result.document_id', $source->id)
                ->assertSet('requestKey', $key)->assertSet('confirmedInput', [])->assertSet('preview', []);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('settlement_corrections', 1);
        } finally {
            app()->instance(CreateSettlementCorrection::class, $real);
        }
    }

    public function test_pending_site_switch_only_looks_up_old_scope_and_keeps_unresolved_input_without_a_write(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $otherSite = Site::factory()->create();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(Form::class, ['receipt' => $receipt->id])->set('form.amount_tendered', '200000')
            ->set('form.reason', 'Số nhận cần xác minh.')->call('review');
        $key = $form->get('requestKey');
        $input = $form->get('confirmedInput');
        $real = app(CreateSettlementCorrection::class);
        app()->instance(CreateSettlementCorrection::class, new CorrectionCreateResponseProbe($real, false));
        try {
            $form->call('post')->assertSet('pending', true);
            session(['crm.site_id' => $otherSite->id]);
            $before = $this->rowDigests();
            $form->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
            $this->assertSame($before, $this->rowDigests());
            $this->assertDatabaseCount('settlement_corrections', 0);
            $form->call('cancelReview')->assertStatus(409);
        } finally {
            app()->instance(CreateSettlementCorrection::class, $real);
        }
    }
}

/** A dropped component response is injected outside the real action transaction. */
final class CorrectionCreateResponseProbe
{
    public function __construct(private CreateSettlementCorrection $real, private bool $afterCommit) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        if ($this->afterCommit) {
            $this->real->handle($actor, $key, $input);
        }
        throw new \RuntimeException($this->afterCommit ? 'Lost response after actual committed correction.' : 'Uncertain transport before sending correction.');
    }
}

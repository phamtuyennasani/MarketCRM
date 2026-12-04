<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Cutover;

use App\Livewire\Cutovers\Form;
use App\Livewire\OpeningReceivables\Form as OpeningForm;
use App\Livewire\Shifts\Index as ShiftIndex;
use App\Models\CashSession;
use App\Models\CashSourceUse;
use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\User;
use App\Modules\Cash\Actions\ConfirmCashSource;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Shifts\Actions\OpenShift;
use Livewire\Livewire;
use RuntimeException;

final class UiTest extends CutoverApiTestCase
{
    public function test_office_cannot_open_a_shift_regardless_of_cutover_or_payment_readiness(): void
    {
        $this->actingAs($this->actor);
        $before = $this->adapterDigest();
        Livewire::test(ShiftIndex::class)->call('openForm')->assertForbidden();
        $this->assertAdapterUnchanged($before);
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $before = $this->adapterDigest();
        Livewire::test(ShiftIndex::class)->call('openForm')->assertForbidden();
        $this->assertAdapterUnchanged($before);
        $this->activateCutover($this->nextCutoverPeriod());
        config(['payments.enabled' => false]);
        $before = $this->adapterDigest();
        Livewire::test(ShiftIndex::class)->call('openForm')->assertForbidden();
        $this->assertAdapterUnchanged($before);
    }

    public function test_office_prepares_freezes_and_activates_cutover_then_reads_cash_opened_by_the_field(): void
    {
        $this->stock();
        $this->actingAs($this->actor);
        $this->get('/crm/receivable-cutovers')->assertOk()->assertSee('Chuyển sổ tài chính');
        $prepare = Livewire::test(Form::class, ['decision' => 'prepare'])->set('form.code', 'UI-CUTOVER')
            ->set('form.source_note', 'Đã đối chiếu sổ tới lần chốt kho cuối.')->call('review')->assertSee('UI-CUTOVER')->call('post')
            ->assertSet('pending', false)->assertSet('result.state', 'PREPARING');
        $this->batch = ReceivableCutoverBatch::query()->whereKey($prepare->get('result.document_id'))->firstOrFail();
        $this->closeLegacy();
        $before = $this->adapterDigest();
        $this->get('/crm/receivable-cutovers/'.$this->batch->id)->assertOk()->assertSee('Mốc khóa thực tế do máy chủ ghi')
            ->assertSee('Đối chiếu và khóa sổ cũ')->assertDontSee('payload_hash');
        $this->assertAdapterUnchanged($before);
        Livewire::test(Form::class, ['decision' => 'freeze', 'batch' => $this->batch->id])->call('review')
            ->assertSee('Sau khi thành công, không mở lại sổ kho cũ.')->call('post')->assertSet('result.state', 'LEGACY_FROZEN');
        $this->batch->refresh();
        Livewire::test(OpeningForm::class, ['customer' => $this->customer->id])->set('form.code', 'UI-OPENING-ZERO')->set('form.opening_amount', '0')
            ->set('form.source_note', 'Tôi đã đối chiếu sổ ngoài và xác nhận nợ đầu bằng 0.')->call('review')->call('post')->assertSet('pending', false);
        $this->assertSame('READY', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->initialization_status);
        $period = $this->nextCutoverPeriod();
        Livewire::test(Form::class, ['decision' => 'activate', 'batch' => $this->batch->id])->set('form.effective_business_period_id', $period)
            ->call('review')->assertSee('Khách chưa đối chiếu vẫn bị chặn giao dịch.')->call('post')->assertSet('result.state', 'ACTIVE');
        config(['payments.enabled' => true]);
        $source = app(ConfirmCashSource::class)->handle($this->actor, 'ui-confirm-source', ['site_id' => $this->site->id, 'code' => 'UI-REAL-CASH', 'confirmed_amount' => '250000',
            'giver_id' => $this->actor->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Tôi tự xác nhận số tiền thực nhận đầu ca.']);
        $before = $this->adapterDigest();
        Livewire::test(ShiftIndex::class)->call('openForm')->assertForbidden();
        $this->assertAdapterUnchanged($before);
        $shift = app(OpenShift::class)->handle($this->actor, 'ui-field-cash-open', ['site_id' => $this->site->id, 'business_period_id' => $period,
            'opening' => ['opening_amount' => '250000', 'cash_source_ids' => [$source['document_id']]]]);
        $this->assertSame($period, $shift['business_period_id']);
        $this->assertSame(1, $shift['version']);
        $this->assertSame(1, $shift['cash_session']['version']);
        $this->get('/crm/shifts/'.$shift['document_id'])->assertOk()->assertSee('Phiên ca 1 · phiên quỹ 1')->assertSee('250.000');
        $this->assertSame('250000', CashSession::query()->sole()->posted_balance);
        $this->assertSame(1, CashSourceUse::count());
    }

    public function test_committed_prepare_response_loss_keeps_frozen_key_input_and_lookup_does_not_prepare_again(): void
    {
        $this->stock();
        $this->actingAs($this->actor);
        $form = Livewire::test(Form::class, ['decision' => 'prepare'])->set('form.code', 'LOST-PREPARE')
            ->set('form.source_note', 'Căn cứ đã xác nhận để chuẩn bị chuyển sổ.')->call('review');
        $input = $form->get('confirmedInput');
        $key = $form->get('requestKey');
        $real = app(PrepareCutover::class);
        app()->instance(PrepareCutover::class, new LostPrepareCutoverResponse($real));
        try {
            $form->call('post')->assertSet('pending', true)->assertSet('confirmedInput', $input)->assertSet('requestKey', $key);
        } finally {
            app()->instance(PrepareCutover::class, $real);
        }
        $batch = ReceivableCutoverBatch::query()->sole();
        $before = $this->adapterDigest();
        $form->call('lookupResult')->assertSet('pending', false)->assertSet('confirmedInput', [])->assertSet('requestKey', $key)->assertSet('result.document_id', $batch->id);
        $this->assertAdapterUnchanged($before);
        $this->assertSame(1, ReceivableCutoverBatch::count());
    }

    public function test_office_reads_a_field_opened_zero_cash_session_but_all_shift_mutations_stay_forbidden(): void
    {
        $period = $this->actualActivatedPeriod();
        $shift = app(OpenShift::class)->handle($this->actor, 'ui-field-zero-open', ['site_id' => $this->site->id, 'business_period_id' => $period,
            'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]]);
        $this->actingAs($this->actor);
        $cash = CashSession::query()->sole();
        config(['payments.enabled' => false]);
        $before = $this->adapterDigest();
        $this->get('/crm/shifts/'.$shift['document_id'])->assertOk()->assertSee('shift-cash-session', false);
        $this->get('/crm/cash-sessions/'.$cash->id)->assertOk();
        foreach (['openForm', 'review', 'post', 'save'] as $method) {
            Livewire::test(ShiftIndex::class)->call($method)->assertForbidden();
        }
        $this->assertAdapterUnchanged($before);
        $this->assertSame('0', $cash->fresh()->posted_balance);
        $this->assertSame(1, CashSourceUse::count());
        $this->assertSame(1, CashSession::count());
    }

    public function test_freeze_review_does_not_silently_refresh_versions_after_another_command_and_can_be_reviewed_again(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->actingAs($this->actor);
        $form = Livewire::test(Form::class, ['decision' => 'freeze', 'batch' => $this->batch->id])->call('review');
        $this->freezeCutover('other-freeze');
        $before = $this->adapterDigest();
        $form->call('post')->assertSet('pending', false)->assertSet('confirmedInput', []);
        $this->assertAdapterUnchanged($before);
        $form->call('refreshContext')->assertSet('context.state', 'LEGACY_FROZEN')->assertSet('requestKey', '');
    }

    public function test_current_profile_and_cash_permissions_are_rechecked_on_existing_crm_pages(): void
    {
        $period = $this->actualActivatedPeriod();
        $opened = app(OpenShift::class)->handle($this->actor, 'read-sidecar-open', ['site_id' => $this->site->id, 'business_period_id' => $period,
            'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]]);
        $this->actingAs($this->actor);
        $this->get('/crm/receivable-cutovers/'.$this->batch->id)->assertOk()->assertSee('cutover-account-progress', false);
        $this->get('/crm/shifts/'.$opened['document_id'])->assertOk()->assertSee('shift-cash-session', false);
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', ['customers.view', 'cash.view'])->pluck('id'));
        $before = $this->adapterDigest();
        $this->get('/crm/receivable-cutovers/'.$this->batch->id)->assertOk()->assertDontSee('cutover-account-progress', false);
        $this->get('/crm/shifts/'.$opened['document_id'])->assertOk()->assertDontSee('shift-cash-session', false);
        $this->assertAdapterUnchanged($before);
    }
}

final class LostPrepareCutoverResponse
{
    public function __construct(private PrepareCutover $real) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        $this->real->handle($actor, $key, $input);
        throw new RuntimeException('Lost response after real prepare commit.');
    }
}

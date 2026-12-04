<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Livewire\TransferResolutions\Compensations\ApplyForm;
use App\Livewire\TransferResolutions\Compensations\CancelForm;
use App\Livewire\TransferResolutions\Compensations\ConfirmForm;
use App\Livewire\TransferResolutions\Compensations\Form;
use App\Livewire\TransferResolutions\Compensations\PostingShow;
use App\Livewire\TransferResolutions\Compensations\Show;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use App\Support\Crm\OfficeChannel;
use Closure;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportReleaseTokens\ReleaseToken;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UiTest extends TransferCompensationTestCase
{
    public function test_multi_endpoint_actor_selects_a_local_site_and_cannot_use_an_unrelated_site(): void
    {
        $transfer = $this->compensationFixture();
        $this->web($this->destination->id, $this->actor);
        Livewire::test(Form::class, ['transfer' => $transfer->id])->assertSet('siteId', '')
            ->assertSee('dusk="command-site-picker"', false)->assertDontSee('dusk="compensation-qty-input"', false);
        Livewire::test(Form::class, ['transfer' => $transfer->id, 'site_id' => $this->destination->id])->assertSet('siteId', $this->destination->id)
            ->assertSee('dusk="compensation-qty-input"', false);
        Livewire::test(Form::class, ['transfer' => $transfer->id, 'site_id' => Site::factory()->create()->id])->assertForbidden();
        $this->assertSame($this->destination->id, session('crm.site_id'));
    }

    public function test_office_creates_and_applies_the_chain_after_field_confirmations_and_can_follow_each_posting(): void
    {
        $transfer = $this->compensationFixture();
        $this->web($this->destination->id, $this->destinationOperator);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $code = $component->get('codeRef');
        $component->assertSet('reviewedInput.code', $code)->assertSet('reviewedInput.qty', '1.000');
        $this->assertSame(0, TransferCompensation::count());
        $component->call('post')->assertRedirect();
        $case = TransferCompensation::query()->sole();
        $this->assertSame($code, $case->code);
        $this->confirmBoth($transfer, ['compensation_id' => $case->id]);
        $this->web($this->destination->id, $this->destinationOperator);
        $events = StockEvent::count();
        $apply = Livewire::test(ApplyForm::class, ['transfer' => $transfer->id, 'compensation' => $case->id])
            ->call('review')->assertHasNoErrors();
        $this->assertNotEmpty($apply->get('reviewedInput.preview_token'));
        $this->assertSame($events, StockEvent::count());
        $apply->call('post')->assertRedirect();
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'compensation' => $case->id])
            ->assertSee('Đã ghi toàn bộ chứng từ')->assertSee('Đã dùng để ghi sổ')
            ->assertSee('dusk="compensation-posting-COUNT_CORRECTION"', false)
            ->assertSee('dusk="compensation-posting-SUPPLEMENT_DISPATCH"', false)
            ->assertSee('dusk="compensation-posting-SUPPLEMENT_RECEIPT"', false);
        $posting = TransferCompensationPosting::query()->where('compensation_id', $case->id)->where('stage', 'SUPPLEMENT_RECEIPT')->sole();
        Livewire::test(PostingShow::class, ['transfer' => $transfer->id, 'compensation' => $case->id, 'posting' => $posting->id])
            ->assertSee($posting->code)->assertSee($this->lots[0]->lot_code)->assertSee('1.000');
        $this->assertSame('21.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->siteQty($this->site));
    }

    public function test_crm_waiting_case_identifies_the_unready_endpoint_and_refresh_does_not_post_when_it_becomes_ready(): void
    {
        $transfer = $this->compensationFixture(openSource: false);
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->web($this->destination->id, $this->destinationOperator);
        $events = StockEvent::count();
        Livewire::test(ApplyForm::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->call('review')->assertHasNoErrors()->call('post')->assertRedirect();
        $show = Livewire::test(Show::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->assertSee('Đang chờ xử lý')->assertSee($this->site->name)->assertSee('Chưa ghi bù, xuất hoặc nhận bổ sung');
        $this->openSourceNextPeriod();
        $show->call('$refresh')->assertSee('Đủ điều kiện, chờ xác nhận ghi sổ');
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(0, TransferCompensationPosting::count());
        Livewire::test(ApplyForm::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->call('review')->assertHasNoErrors()->call('post')->assertRedirect();
        $this->assertSame('POSTED', TransferCompensation::query()->sole()->status);
    }

    public function test_physical_compensation_confirmation_is_field_only_in_routes_commands_and_old_snapshots(): void
    {
        $transfer = $this->compensationFixture(countCorrection: false);
        $case = $this->createCompensation($transfer, $this->compensationInput($transfer, '0.4'));
        $this->web($this->site->id, $this->sourceOperator);
        $this->get(route('crm.transfers.compensations.confirm', [$transfer->id, $case['compensation_id']]))->assertForbidden();
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->assertDontSee('dusk="compensation-confirm-basis"', false)->assertSee('dusk="compensation-apply"', false);
        foreach (['review', 'post', 'retry', 'lookupResult'] as $method) {
            $this->fieldOnly(fn () => (new ConfirmForm)->{$method}());
        }
        $component = app('livewire')->new(ConfirmForm::class);
        $component->transferId = $transfer->id;
        $component->compensationId = $case['compensation_id'];
        $component->siteId = $this->site->id;
        $component->sourceVersion = 1;
        $component->requestKey = 'old-confirmation-request';
        $component->codeRef = 'old-confirmation-reference';
        $component->reviewedInput = ['site_id' => $this->site->id, 'version' => 1, 'proof_note' => 'Old browser proof'];
        $component->pending = true;
        $context = new ComponentContext($component);
        $context->addMemo('children', []);
        $context->addMemo('locale', app()->getLocale());
        $context->addMemo('release', ReleaseToken::generate($component));
        $snapshot = app('livewire')->snapshot($component, $context);
        $this->fieldOnly(fn () => app(HandleComponents::class)->update($snapshot, [], [['method' => 'post', 'params' => []]]));
        $this->assertSame(0, TransferCompensationConfirmation::count());
    }

    public function test_initial_write_revoke_after_create_review_retains_fields_and_key_without_entering_unknown_pending(): void
    {
        $transfer = $this->compensationFixture();
        $this->web($this->destination->id, $this->destinationOperator);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $payload = $component->get('reviewedInput');
        $key = $component->get('requestKey');
        $code = $component->get('codeRef');
        $fields = $component->get('form');
        $requests = RequestResult::count();
        $this->destinationOperator->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'transfers.reconcile')->sole());
        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)
            ->assertSet('requestKey', $key)->assertSet('codeRef', $code)->assertSet('reviewedInput', $payload)->assertSet('form', $fields)
            ->assertSee('Chưa gửi yêu cầu mới')->assertDispatched('crm-command-resolved');
        $this->assertSame(0, TransferCompensation::count());
        $this->assertSame($requests, RequestResult::count());
    }

    public function test_lost_resolve_response_retries_the_committed_result_from_client_pending_false_after_write_revoke_and_site_change(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->web($this->destination->id, $this->destinationOperator);
        $component = Livewire::test(ApplyForm::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->call('review')->assertHasNoErrors()->assertSet('pending', false)
            ->assertSee('dusk="compensation-retry"', false)->assertSee('dusk="compensation-lookup"', false);
        $key = $component->get('requestKey');
        $input = $component->get('reviewedInput');
        app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], $key, $input);
        $events = StockEvent::count();
        $requests = RequestResult::count();
        $this->destinationOperator->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'transfers.reconcile')->sole());
        session()->put('crm.site_id', $this->site->id);
        $component->assertSet('pending', false)->call('retry')->assertRedirect()->assertSet('requestKey', $key)->assertSet('reviewedInput', $input);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame($requests, RequestResult::count());
        $this->assertSame(3, TransferCompensationPosting::count());
        $this->assertSame('21.000', $this->siteQty($this->destination));
    }

    public function test_unknown_create_response_keeps_the_stable_code_payload_and_key_for_lookup_and_retry(): void
    {
        $transfer = $this->compensationFixture();
        $this->web($this->destination->id, $this->destinationOperator);
        $component = $this->createForm($transfer)->call('review')->assertHasNoErrors();
        $key = $component->get('requestKey');
        $code = $component->get('codeRef');
        $payload = $component->get('reviewedInput');
        $hook = 'eloquent.created: '.AuditLog::class;
        Event::listen($hook, fn () => throw new RuntimeException('Injected unknown compensation creation result.'));
        try {
            $component->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)
                ->assertSet('codeRef', $code)->assertSet('reviewedInput', $payload)->assertNotDispatched('crm-command-resolved');
        } finally {
            Event::forget($hook);
        }
        $this->assertSame(0, TransferCompensation::count());
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key);
        $component->call('retry')->assertRedirect();
        $this->assertSame(1, TransferCompensation::count());
        $this->assertSame($code, TransferCompensation::query()->sole()->code);
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_read_only_endpoint_can_follow_posting_history_but_has_no_mutation_routes_or_buttons(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $this->resolveCompensation($transfer, $case);
        $reader = $this->operator($this->site, ['transfers.view']);
        $this->web($this->site->id, $reader);
        $params = [$transfer->id, $case['compensation_id']];
        $this->get(route('crm.transfers.compensations.show', $params))->assertOk()->assertSee('Đã ghi toàn bộ chứng từ')
            ->assertDontSee('dusk="compensation-confirm-basis"', false)->assertDontSee('dusk="compensation-apply"', false);
        $posting = TransferCompensationPosting::query()->where('stage', 'COUNT_CORRECTION')->sole();
        $this->get(route('crm.transfers.compensations.posting', [...$params, $posting->id]))->assertOk()->assertSee($posting->code);
        $this->get(route('crm.transfers.compensations.create', $transfer->id))->assertForbidden();
        foreach (['confirm', 'apply', 'cancel'] as $action) {
            $this->get(route('crm.transfers.compensations.'.$action, $params))->assertForbidden();
        }
    }

    public function test_crm_cancel_keeps_the_original_excess_and_posts_no_stock_document(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->web($this->destination->id, $this->destinationOperator);
        $events = StockEvent::count();
        Livewire::test(CancelForm::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->set('form.reason', 'Dừng hồ sơ khi hai bên cần xác minh lại chứng từ.')->call('review')->assertHasNoErrors()
            ->call('post')->assertRedirect();
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'compensation' => $case['compensation_id']])
            ->assertSee('Đã hủy hồ sơ chưa ghi kho')->assertSee('Dừng hồ sơ khi hai bên cần xác minh lại chứng từ.');
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', TransferDiscrepancy::query()->sole()->unresolved_qty);
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    private function fieldOnly(Closure $command): void
    {
        try {
            $command();
            $this->fail('Office cannot confirm physical evidence at either endpoint.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame(OfficeChannel::FIELD_APP_MESSAGE, $exception->getMessage());
        }
    }

    private function web(string $siteId, User $actor): void
    {
        $this->actingAs($actor, 'web')->withSession(['crm.site_id' => $siteId]);
    }

    /** @return Testable<Form> */
    private function createForm(Transfer $transfer): Testable
    {
        return Livewire::test(Form::class, ['transfer' => $transfer->id])
            ->set('form.discrepancy_id', TransferDiscrepancy::query()->where('transfer_id', $transfer->id)->where('type', 'EXCESS')->sole()->id)
            ->set('form.mode', 'COUNT_CORRECTION')->set('form.correction_of_line_id', $this->correctionLine->id)
            ->set('form.qty', '1')->set('form.reason', 'Bù đúng phần điều chỉnh sai và ghi đủ chứng từ xuất nhận bổ sung.');
    }
}

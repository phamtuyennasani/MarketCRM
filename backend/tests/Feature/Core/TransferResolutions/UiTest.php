<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Livewire\TransferResolutions\CloseForm;
use App\Livewire\TransferResolutions\ConfirmForm;
use App\Livewire\TransferResolutions\ReceiveForm;
use App\Livewire\TransferResolutions\ReturnForm;
use App\Livewire\TransferResolutions\Show;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferResolution;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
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

class UiTest extends TransferResolutionTestCase
{
    public function test_office_reads_return_receipts_from_the_field_without_physical_action_links(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $receipt = $this->receiveReturn($transfer, $resolution, '0.4');
        $resolution['resolution_version'] = $receipt['resolution_version'];
        $this->receiveReturn($transfer, $resolution, '0.6', 'second-weighing', 'second-receipt', 'HOLD');
        $this->actingAs($this->actor, 'web');
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->assertSee('Nguồn đã nhận đủ')->assertSee('0.400')->assertSee('0.600')->assertSee('Tạm giữ')
            ->assertDontSee('dusk="return-receive"', false)->assertDontSee('dusk="return-confirm-remainder"', false);
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->siteQty($this->site, 'HOLD'));
    }

    public function test_field_return_routes_commands_and_signed_old_snapshots_are_rejected(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $this->actingAs($this->actor, 'web');
        $this->get(route('crm.transfers.returns.create', $transfer->id))->assertForbidden();
        foreach (['receive', 'confirm'] as $action) {
            $this->get(route('crm.transfers.returns.'.$action, [$transfer->id, $resolution['resolution_id']]))->assertForbidden();
        }
        foreach ([ReturnForm::class, ReceiveForm::class, ConfirmForm::class] as $class) {
            foreach (['review', 'post', 'retry', 'lookupResult'] as $method) {
                $this->fieldOnly(fn () => (new $class)->{$method}());
            }
            $component = app('livewire')->new($class);
            $component->transferId = $transfer->id;
            $component->resolutionId = $class === ReturnForm::class ? null : $resolution['resolution_id'];
            $component->siteId = $this->site->id;
            $component->sourceVersion = $transfer->fresh()->version;
            $component->requestKey = 'legacy-return-request';
            $component->documentRef = 'legacy-return-reference';
            $component->confirmedInput = ['version' => $transfer->fresh()->version];
            $component->pending = true;
            $context = new ComponentContext($component);
            $context->addMemo('children', []);
            $context->addMemo('locale', app()->getLocale());
            $context->addMemo('release', ReleaseToken::generate($component));
            $snapshot = app('livewire')->snapshot($component, $context);
            $this->fieldOnly(fn () => app(HandleComponents::class)->update($snapshot, [], [['method' => 'post', 'params' => []]]));
        }
        $this->assertSame(0, TransferReturnReceipt::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_office_can_close_a_confirmed_remainder_without_recording_a_new_physical_movement(): void
    {
        [$transfer, $resolution, $confirmation] = $this->confirmedRemainder();
        $events = StockEvent::count();
        $this->actingAs($this->actor, 'web');
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->assertSee('dusk="return-close-remainder"', false)->assertDontSee('dusk="return-confirm-remainder"', false);
        $this->closeForm($transfer, $resolution['resolution_id'], $confirmation->id)->call('review')->assertHasNoErrors()
            ->call('post')->assertRedirect();
        Livewire::test(Show::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->assertSee('Đã đóng phần chưa nhận')->assertSee('0.600')->assertSee('Chứng từ đóng phần dư');
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.600', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_revocation_after_office_close_review_prevents_a_new_request_and_preserves_the_review(): void
    {
        [$transfer, $resolution, $confirmation] = $this->confirmedRemainder();
        $this->actingAs($this->actor, 'web');
        $component = $this->closeForm($transfer, $resolution['resolution_id'], $confirmation->id)->call('review')->assertHasNoErrors();
        $input = $component->get('confirmedInput');
        $key = $component->get('requestKey');
        $requests = RequestResult::count();
        $this->actor->roles()->sole()->permissions()->detach(Permission::where('code', 'transfers.reconcile')->sole());
        $component->call('post')->assertSet('pending', false)->assertSet('needsReview', true)->assertSet('confirmedInput', $input)
            ->assertSet('requestKey', $key)->assertSee('Chưa gửi yêu cầu mới');
        $this->assertSame($requests, RequestResult::count());
        $this->assertSame('0.600', TransferResolution::sole()->reserved_qty);
    }

    public function test_unknown_office_close_result_keeps_the_request_until_lookup_and_retry(): void
    {
        [$transfer, $resolution, $confirmation] = $this->confirmedRemainder();
        $this->actingAs($this->actor, 'web');
        $component = $this->closeForm($transfer, $resolution['resolution_id'], $confirmation->id)->call('review')->assertHasNoErrors();
        $key = $component->get('requestKey');
        $input = $component->get('confirmedInput');
        $event = 'eloquent.created: '.AuditLog::class;
        Event::listen($event, fn () => throw new RuntimeException('Unknown office remainder closure result.'));
        try {
            $component->call('post')->assertSet('pending', true)->assertSet('requestKey', $key)->assertSet('confirmedInput', $input);
        } finally {
            Event::forget($event);
        }
        $component->call('lookupResult')->assertSet('pending', true)->assertSet('requestKey', $key);
        $component->call('retry')->assertRedirect();
        $this->assertSame('0.000', TransferResolution::sole()->reserved_qty);
    }

    public function test_revoked_field_confirmer_is_not_a_current_basis_for_office_closure(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $source = $this->endpointActor($this->site, ['transfers.view', 'transfers.reconcile']);
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($source, $transfer->id, $resolution['resolution_id'],
            'ui-confirm-before-revoke', $this->confirmationInput($transfer, $resolution));
        $source->sites()->detach($this->site);
        $this->actingAs($this->actor, 'web');
        Livewire::test(CloseForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution['resolution_id']])
            ->assertDontSee('value="'.$confirmation['confirmation_id'].'"', false);
    }

    /** @return array{Transfer, array<string, mixed>, TransferReturnConfirmation} */
    private function confirmedRemainder(): array
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $receipt = $this->receiveReturn($transfer, $resolution, '0.4');
        $resolution['resolution_version'] = $receipt['resolution_version'];
        app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'],
            'field-confirm-remainder', $this->confirmationInput($transfer, $resolution));

        return [$transfer, $resolution, TransferReturnConfirmation::sole()];
    }

    /** @return Testable<CloseForm> */
    private function closeForm(Transfer $transfer, string $resolution, string $confirmation): Testable
    {
        return Livewire::test(CloseForm::class, ['transfer' => $transfer->id, 'resolution' => $resolution])
            ->set('form.confirmation_id', $confirmation)->set('form.reason', 'Đóng phiếu trả, tiếp tục đối soát phần chưa về nguồn');
    }

    private function fieldOnly(Closure $command): void
    {
        try {
            $command();
            $this->fail('Office must reject the physical return operation.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame(OfficeChannel::FIELD_APP_MESSAGE, $exception->getMessage());
        }
    }
}

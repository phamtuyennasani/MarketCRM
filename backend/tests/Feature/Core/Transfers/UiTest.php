<?php

namespace Tests\Feature\Core\Transfers;

use App\Livewire\Transfers\DispatchForm;
use App\Livewire\Transfers\Form;
use App\Livewire\Transfers\Index;
use App\Livewire\Transfers\InspectionForm;
use App\Livewire\Transfers\ReceiveForm;
use App\Livewire\Transfers\Show;
use App\Livewire\Transfers\TransitWasteForm;
use App\Models\StockEvent;
use App\Models\TransferReceipt;
use App\Support\Crm\OfficeChannel;
use Closure;
use Livewire\Features\SupportReleaseTokens\ReleaseToken;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Livewire\Mechanisms\HandleComponents\HandleComponents;
use Symfony\Component\HttpKernel\Exception\HttpException;

class UiTest extends TransferTestCase
{
    public function test_office_routes_reject_physical_transfer_operations_even_for_an_authorized_manager(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->actingAs($this->actor, 'web');
        $events = StockEvent::count();
        $this->get(route('crm.transfers.create'))->assertForbidden()->assertSee('Thực hiện thao tác này trên ứng dụng Flutter.');
        foreach (['edit', 'dispatch', 'receive', 'inspection', 'transit-waste'] as $action) {
            $this->get(route('crm.transfers.'.$action, $transfer->id))->assertForbidden();
        }
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('DRAFT', $transfer->fresh()->status);
    }

    public function test_physical_command_methods_and_old_signed_livewire_snapshots_cannot_bypass_the_office_boundary(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->actingAs($this->actor, 'web');
        foreach ([Form::class => ['save', 'cancel', 'post', 'retry', 'lookupResult'],
            DispatchForm::class => ['viewPreview', 'post', 'retry', 'lookupResult'],
            ReceiveForm::class => ['viewPreview', 'post', 'retry', 'lookupResult'],
            InspectionForm::class => ['viewPreview', 'post'], TransitWasteForm::class => ['viewPreview', 'post']] as $class => $methods) {
            foreach ($methods as $method) {
                $this->fieldOnly(fn () => (new $class)->{$method}());
            }
            $component = app('livewire')->new($class);
            $component->siteId = $this->site->id;
            $component->transferId = $transfer->id;
            $component->requestKey = 'old-browser-request';
            $component->confirmedInput = ['version' => 1];
            $component->pending = true;
            $context = new ComponentContext($component);
            $context->addMemo('children', []);
            $context->addMemo('locale', app()->getLocale());
            $context->addMemo('release', ReleaseToken::generate($component));
            $snapshot = app('livewire')->snapshot($component, $context);
            $this->fieldOnly(fn () => app(HandleComponents::class)->update($snapshot, [], [['method' => 'post', 'params' => []]]));
        }
        $this->assertSame('DRAFT', $transfer->fresh()->status);
        $this->assertSame(0, TransferReceipt::count());
    }

    public function test_office_reads_field_receipts_and_discrepancies_without_physical_action_links(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->receiptInput($transfer, '20');
        $input['lines'][0]['declared_qty'] = '21';
        $input['lines'][0]['observed_location'] = 'Khu cân riêng';
        $input['lines'][0]['reason'] = 'Thừa đang xác minh';
        $this->receiveTransfer($transfer, $input);
        $this->actingAs($this->actor, 'web');
        Livewire::test(Show::class, ['transfer' => $transfer->id])->assertSee('21.000')->assertSee('Khu cân riêng')
            ->assertSee('dusk="transfer-compensation-create"', false)->assertDontSee('dusk="transfer-edit"', false)
            ->assertDontSee('dusk="transfer-dispatch"', false)->assertDontSee('dusk="transfer-receive"', false)
            ->assertDontSee('dusk="transfer-inspection"', false)->assertDontSee('dusk="transfer-return-create"', false)
            ->assertDontSee('dusk="transfer-waste"', false);
        Livewire::test(Index::class)->assertSee($transfer->code)->assertDontSee('dusk="transfer-create"', false)
            ->set('filterSiteId', $this->destination->id)->assertSee($transfer->code)
            ->set('fromAt', '2026-02-30T12:00')->assertSee('Ngày giờ tra cứu không hợp lệ');
    }

    private function fieldOnly(Closure $command): void
    {
        try {
            $command();
            $this->fail('Office must reject a field operation before executing it.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame(OfficeChannel::FIELD_APP_MESSAGE, $exception->getMessage());
        }
    }
}

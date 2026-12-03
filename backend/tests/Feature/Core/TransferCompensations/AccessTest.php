<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\Permission;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Modules\Transfers\Actions\CancelTransferCompensation;
use App\Modules\Transfers\Actions\ConfirmTransferCompensation;
use App\Modules\Transfers\Actions\CreateTransferCompensation;
use App\Modules\Transfers\Actions\PreviewTransferCompensation;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use PHPUnit\Framework\Attributes\DataProvider;

class AccessTest extends TransferCompensationTestCase
{
    public function test_source_and_destination_actors_cannot_confirm_on_behalf_of_the_other_endpoint(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $this->forbidden(fn () => app(ConfirmTransferCompensation::class)->handle($this->sourceOperator, $transfer->id, $case['compensation_id'],
            'source-cannot-confirm-destination', $this->confirmationInput($transfer, $case, false)));
        $this->forbidden(fn () => app(ConfirmTransferCompensation::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'],
            'destination-cannot-confirm-source', $this->confirmationInput($transfer, $case, true)));
        $this->assertSame(0, TransferCompensationConfirmation::count());
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_source_confirmation_requires_each_stock_and_correction_permission_at_the_source(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        foreach (['transfers.view', 'transfers.reconcile', 'transfers.create', 'stock.view', 'inventory.adjust'] as $code) {
            $permission = Permission::query()->where('code', $code)->sole();
            $role = $this->sourceOperator->roles()->sole();
            $role->permissions()->detach($permission);
            $this->forbidden(fn () => app(ConfirmTransferCompensation::class)->handle($this->sourceOperator, $transfer->id, $case['compensation_id'],
                'missing-source-'.$code, $this->confirmationInput($transfer, $case, true)));
            $role->permissions()->attach($permission);
        }
        $this->assertSame(0, TransferCompensationConfirmation::count());
    }

    /** @return array<string, array{bool}> */
    public static function stockModes(): array
    {
        return ['count correction' => [true], 'available stock' => [false]];
    }

    #[DataProvider('stockModes')]
    public function test_current_confirmer_authority_is_rechecked_before_any_posting(bool $countCorrection): void
    {
        $transfer = $this->compensationFixture(countCorrection: $countCorrection);
        $case = $this->createCompensation($transfer);
        $this->confirmBoth($transfer, $case);
        $events = StockEvent::count();
        $this->sourceOperator->sites()->detach($this->site);
        $facts = $this->facts($transfer, $case);
        $this->assertSame(['SOURCE' => false, 'DESTINATION' => true], $facts['confirmation_valid']);
        $result = $this->resolveCompensation($transfer, $case);
        $this->assertSame('WAITING', $result['status']);
        $this->assertContains('SOURCE_CONFIRMATION_REQUIRED', array_column($result['wait_reasons'], 'code'));
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(0, TransferCompensationPosting::count());
    }

    public function test_an_actor_assigned_to_neither_endpoint_cannot_read_preview_or_mutate_the_case(): void
    {
        $transfer = $this->compensationFixture();
        $case = $this->createCompensation($transfer);
        $outsider = $this->operator(Site::factory()->create(), ['transfers.view', 'transfers.reconcile', 'transfers.create',
            'transfers.receive', 'stock.view', 'inventory.adjust']);
        $base = ['site_id' => $this->destination->id, 'version' => 1];
        $this->forbidden(fn () => app(CreateTransferCompensation::class)->handle($outsider, $transfer->id, 'outsider-create',
            $this->compensationInput($transfer, code: 'OUTSIDER-CASE')));
        $this->forbidden(fn () => app(PreviewTransferCompensation::class)->handle($outsider, $transfer->id, $case['compensation_id'], $base));
        $this->forbidden(fn () => app(ConfirmTransferCompensation::class)->handle($outsider, $transfer->id, $case['compensation_id'], 'outsider-confirm',
            $this->confirmationInput($transfer, $case, false)));
        $this->forbidden(fn () => app(ResolveTransferDifference::class)->handle($outsider, $transfer->id, $case['compensation_id'], 'outsider-resolve',
            $this->resolveInput($transfer, $case)));
        $this->forbidden(fn () => app(CancelTransferCompensation::class)->handle($outsider, $transfer->id, $case['compensation_id'], 'outsider-cancel',
            [...$base, 'reason' => 'Không được hủy hồ sơ của điểm khác.']));
        $this->assertSame(0, TransferCompensationConfirmation::count());
        $this->assertSame(0, TransferCompensationPosting::count());
    }
}

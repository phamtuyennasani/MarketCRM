<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Feature\Core\Transfers\TransferTestCase;

abstract class TransferResolutionTestCase extends TransferTestCase
{
    protected function returnFixture(string $receivedQty = '19'): Transfer
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->receiptInput($transfer, $receivedQty, 'destination-weighing');
        $input['inspection_completed'] = true;
        $input['notes'] = 'Đã kiểm xong chuyến; phần thiếu được theo dõi để trả về nguồn.';
        $this->receiveTransfer($transfer, $input);

        return $transfer->fresh();
    }

    /** @return array<string, mixed> */
    protected function returnInput(Transfer $transfer, string $qty = '1', string $code = 'RETURN-ONE'): array
    {
        $short = TransferDiscrepancy::query()->where('transfer_id', $transfer->id)->where('type', 'SHORT')->sole();

        return ['type' => 'RETURN_TO_SOURCE', 'version' => $transfer->fresh()->version,
            'expected_shift_id' => $this->destinationShift, 'code' => $code, 'transfer_line_id' => $short->transfer_line_id,
            'discrepancy_id' => $short->id, 'qty' => $qty, 'handed_over_by' => 'Người giao hàng thử',
            'reason' => 'Chuyển phần chưa nhận vào sổ về lại điểm nguồn.'];
    }

    /** @return array<string, mixed> */
    protected function reserveReturn(Transfer $transfer, string $qty = '1', string $key = 'return-create', string $code = 'RETURN-ONE'): array
    {
        return app(CreateTransferReturn::class)->handle($this->actor, $transfer->id, $key, $this->returnInput($transfer, $qty, $code));
    }

    /** @param array<string, mixed> $resolution
     * @return array<string, mixed>
     */
    protected function returnReceiptInput(Transfer $transfer, array $resolution, string $qty = '1', string $ref = 'return-weighing', string $condition = 'SELLABLE'): array
    {
        return ['version' => $transfer->fresh()->version, 'resolution_version' => $resolution['resolution_version'],
            'expected_shift_id' => $this->shift, 'receipt_ref' => $ref, 'qty' => $qty, 'condition' => $condition,
            'notes' => 'Điểm nguồn đã cân thực nhận.'];
    }

    /** @param array<string, mixed> $resolution
     * @return array<string, mixed>
     */
    protected function receiveReturn(Transfer $transfer, array $resolution, string $qty = '1', string $ref = 'return-weighing', string $key = 'return-receive', string $condition = 'SELLABLE'): array
    {
        return app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], $key,
            $this->returnReceiptInput($transfer, $resolution, $qty, $ref, $condition));
    }

    /** @param array<string, mixed> $resolution
     * @return array<string, mixed>
     */
    protected function confirmationInput(Transfer $transfer, array $resolution): array
    {
        return ['version' => $transfer->fresh()->version, 'resolution_version' => $resolution['resolution_version'],
            'expected_shift_id' => $this->shift, 'proof_note' => 'Nguồn xác nhận số đã nhận và phần còn lại chưa nhận.'];
    }

    /** @param array<string, mixed> $resolution
     * @return array<string, mixed>
     */
    protected function closeRemainderInput(Transfer $transfer, array $resolution, string $confirmationId): array
    {
        return ['version' => $transfer->fresh()->version, 'resolution_version' => $resolution['resolution_version'],
            'expected_shift_id' => $this->destinationShift, 'confirmation_id' => $confirmationId,
            'reason' => 'Hai đầu xác nhận đóng phần chưa nhận; tiếp tục đối soát tại TRANSIT.'];
    }

    /** @param list<string> $permissions */
    protected function endpointActor(Site $site, array $permissions = ['transfers.view', 'transfers.reconcile', 'transfers.receive']): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $actor->roles()->attach($role);
        $actor->sites()->attach($site);

        return $actor;
    }

    protected function forbidden(Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected endpoint authorization to deny the command.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    protected function assertReturnMovement(string $eventId, string $qty, string $condition = 'SELLABLE'): void
    {
        $movements = StockEvent::query()->findOrFail($eventId)->movements()->get();
        $this->assertCount(2, $movements);
        $this->assertSame([$this->lots[0]->id], $movements->pluck('lot_id')->unique()->values()->all());
        $this->assertSame($qty, $movements->where('location_type', 'SITE')->sole()->qty_delta);
        $this->assertSame($this->site->id, $movements->where('location_type', 'SITE')->sole()->site_id);
        $this->assertSame($condition, $movements->where('location_type', 'SITE')->sole()->condition);
        $this->assertSame('-'.$qty, $movements->where('location_type', 'TRANSIT')->sole()->qty_delta);
    }
}

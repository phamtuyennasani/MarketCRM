<?php

namespace Tests\Feature\Core\TransferCompensations;

use App\Models\InventoryAdjustmentLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\ConfirmTransferCompensation;
use App\Modules\Transfers\Actions\CreateTransferCompensation;
use App\Modules\Transfers\Actions\PreviewTransferCompensation;
use App\Modules\Transfers\Actions\ResolveTransferDifference;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use Closure;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Core\Transfers\TransferTestCase;
use Tests\Unit\Shared\FrozenClock;

abstract class TransferCompensationTestCase extends TransferTestCase
{
    protected ?InventoryAdjustmentLine $correctionLine = null;

    protected ?StockCount $originalCount = null;

    protected ?ShiftCloseSnapshot $originalSnapshot = null;

    protected string $originalSourceShift;

    protected User $sourceOperator;

    protected User $destinationOperator;

    protected ?Transfer $otherTransfer = null;

    protected function compensationFixture(bool $countCorrection = true, bool $openSource = true, string $excess = '1', string $sourceActual = '0', bool $secondTransfer = false): Transfer
    {
        $this->transferStock([Quantity::of('20')->plus(Quantity::of($excess))->toString()]);
        $recorded = $secondTransfer ? '10' : '20';
        $transfer = $this->createTransfer($recorded);
        $this->dispatchTransfer($transfer);
        if ($secondTransfer) {
            $this->otherTransfer = $this->createTransfer('10', key: 'compensation-secondary-create');
            $this->dispatchTransfer($this->otherTransfer, 'compensation-secondary-dispatch');
        }
        $input = $this->receiptInput($transfer, $recorded, 'physical-twenty-one');
        $input['inspection_completed'] = true;
        $input['notes'] = 'Đích đã cân xong và giữ riêng lượng chưa có chứng từ xuất.';
        $input['lines'][0]['declared_qty'] = Quantity::of($recorded)->plus(Quantity::of($excess))->toString();
        $input['lines'][0]['observed_location'] = 'Khu hàng chờ xác minh tại điểm đích';
        $input['lines'][0]['reason'] = 'Thực gửi thêm cùng lô nhưng chứng từ ban đầu chỉ ghi 20kg.';
        $this->receiveTransfer($transfer, $input);
        if ($this->otherTransfer !== null) {
            $secondInput = $this->receiptInput($this->otherTransfer, '10', 'secondary-physical-weighing');
            $secondInput['lines'][0] = [...$input['lines'][0], 'transfer_line_id' => $this->otherTransfer->lines()->sole()->id];
            $secondInput['inspection_completed'] = true;
            $this->receiveTransfer($this->otherTransfer, $secondInput, 'compensation-secondary-receipt');
        }
        $this->originalSourceShift = $this->shift;
        if ($countCorrection) {
            $this->originalCount = $this->approveCount($this->saveCount($this->beginCount(), [
                $this->lots[0]->id.'|SELLABLE' => ['actual_qty' => $sourceActual,
                    ...(Quantity::of($sourceActual)->compareTo(Quantity::of($excess)) > 0
                        ? ['verification_note' => 'Đã xác minh nguồn hàng của phần thực cân tăng trên lô đã biết.'] : [])],
            ]));
            $this->closeCount($this->originalCount);
            $this->correctionLine = InventoryAdjustmentLine::query()->where('lot_id', $this->lots[0]->id)
                ->whereHas('document', fn ($query) => $query->where('stock_count_id', $this->originalCount->id))->sole();
            $this->originalSnapshot = ShiftCloseSnapshot::query()->where('shift_id', $this->originalSourceShift)->sole();
            if ($openSource) {
                $this->openSourceNextPeriod();
            }
        }
        $this->sourceOperator = $this->operator($this->site, ['transfers.view', 'transfers.reconcile', 'transfers.create', 'stock.view', 'inventory.adjust']);
        $this->destinationOperator = $this->operator($this->destination, ['transfers.view', 'transfers.reconcile', 'transfers.receive']);

        return $transfer->fresh();
    }

    protected function openSourceNextPeriod(): void
    {
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T10:00:00.123456Z')));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'compensation-next-period', [
            'start_date' => '2026-12-03', 'end_date' => '2026-12-04',
        ]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'compensation-activate-period', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'compensation-open-source', [
            'site_id' => $this->site->id, 'business_period_id' => $period['document_id'],
        ])['document_id'];
    }

    /** @return array<string, mixed> */
    protected function compensationInput(Transfer $transfer, string $qty = '1', string $code = 'COMPENSATION-ONE', ?string $mode = null): array
    {
        return ['site_id' => $this->destination->id, 'version' => $transfer->fresh()->version, 'code' => $code,
            'discrepancy_id' => TransferDiscrepancy::query()->where('transfer_id', $transfer->id)->where('type', 'EXCESS')->sole()->id,
            'qty' => $qty, 'mode' => $mode ?? ($this->correctionLine === null ? 'AVAILABLE_STOCK' : 'COUNT_CORRECTION'),
            'correction_of_line_id' => $this->correctionLine?->id, 'receipt_condition' => 'SELLABLE',
            'reason' => 'Liên kết hàng thừa đã cân với phần xuất thiếu chứng từ, giữ nguyên biên bản chốt cũ.'];
    }

    /** @param array<string, mixed>|null $input
     * @return array<string, mixed>
     */
    protected function createCompensation(Transfer $transfer, ?array $input = null, string $key = 'compensation-create'): array
    {
        return app(CreateTransferCompensation::class)->handle($this->destinationOperator, $transfer->id, $key, $input ?? $this->compensationInput($transfer));
    }

    /** @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    protected function facts(Transfer $transfer, array $case): array
    {
        return app(TransferCompensationFacts::class)->read($transfer->fresh(), TransferCompensation::query()->findOrFail($case['compensation_id']), false, 'mysql');
    }

    /** @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    protected function confirmationInput(Transfer $transfer, array $case, bool $source): array
    {
        $facts = $this->facts($transfer, $case);

        return ['site_id' => $source ? $this->site->id : $this->destination->id,
            'version' => TransferCompensation::query()->findOrFail($case['compensation_id'])->version,
            'basis_fingerprint' => $facts[$source ? 'source_fingerprint' : 'destination_fingerprint'],
            'proof_note' => $source ? 'Nguồn xác minh lượng xuất thiếu và chứng từ kiểm kê liên quan.' : 'Đích xác minh lượng cân thừa giữ riêng, chưa được ghi nhận hai lần.'];
    }

    /** @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    protected function confirmCompensation(Transfer $transfer, array $case, bool $source, ?string $key = null): array
    {
        return app(ConfirmTransferCompensation::class)->handle($source ? $this->sourceOperator : $this->destinationOperator,
            $transfer->id, $case['compensation_id'], $key ?? ($source ? 'compensation-confirm-source' : 'compensation-confirm-destination'),
            $this->confirmationInput($transfer, $case, $source));
    }

    /** @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    protected function previewCompensation(Transfer $transfer, array $case): array
    {
        return app(PreviewTransferCompensation::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], [
            'site_id' => $this->destination->id, 'version' => TransferCompensation::query()->findOrFail($case['compensation_id'])->version,
        ]);
    }

    /** @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    protected function resolveInput(Transfer $transfer, array $case): array
    {
        return ['site_id' => $this->destination->id, 'version' => TransferCompensation::query()->findOrFail($case['compensation_id'])->version,
            'preview_token' => $this->previewCompensation($transfer, $case)['preview_token']];
    }

    /** @param array<string, mixed> $case
     * @return array<string, mixed>
     */
    protected function resolveCompensation(Transfer $transfer, array $case, string $key = 'compensation-resolve'): array
    {
        return app(ResolveTransferDifference::class)->handle($this->destinationOperator, $transfer->id, $case['compensation_id'], $key,
            $this->resolveInput($transfer, $case));
    }

    /** @param array<string, mixed> $case */
    protected function confirmBoth(Transfer $transfer, array $case): void
    {
        $this->confirmCompensation($transfer, $case, true);
        $this->confirmCompensation($transfer, $case, false);
    }

    /** @param array<string, mixed> $result */
    protected function assertPostedChain(array $result, bool $countCorrection, string $qty = '1.000', string $condition = 'SELLABLE'): void
    {
        $postings = TransferCompensationPosting::query()->where('compensation_id', $result['compensation_id'])->get();
        $this->assertCount($countCorrection ? 3 : 2, $postings);
        $this->assertEqualsCanonicalizing($postings->modelKeys(), $result['posting_ids']);
        $events = StockEvent::query()->whereIn('id', $result['stock_event_ids'])->get();
        $expectedTypes = ['TRANSFER_ADDITIONAL_DISPATCH', 'TRANSFER_ADDITIONAL_RECEIPT'];
        if ($countCorrection) {
            $expectedTypes[] = 'COUNT_COMPENSATION';
        }
        $this->assertEqualsCanonicalizing($expectedTypes, $events->pluck('type')->all());
        $this->assertEqualsCanonicalizing($postings->modelKeys(), $events->pluck('source_document_id')->all());
        foreach ($postings as $posting) {
            $source = $posting->stage !== 'SUPPLEMENT_RECEIPT';
            $this->assertSame('POSTED', $posting->status);
            $this->assertSame($qty, $posting->qty);
            $this->assertSame($source ? $this->sourceOperator->id : $this->destinationOperator->id, $posting->posted_by);
            $this->assertSame($this->destinationOperator->id, $posting->created_by);
            $this->assertSame($source ? $this->shift : $this->destinationShift, $posting->shift_id);
            $event = $events->where('source_document_id', $posting->id)->sole();
            $this->assertSame($posting->posted_by, $event->actor_id);
            $movements = $event->movements()->get();
            $this->assertSame([$this->lots[0]->id], $movements->pluck('lot_id')->unique()->values()->all());
            $this->assertCount($posting->stage === 'COUNT_CORRECTION' ? 1 : 2, $movements);
            if ($posting->stage === 'COUNT_CORRECTION') {
                $this->assertSame($qty, $movements->sole()->qty_delta);
                $this->assertSame($this->site->id, $movements->sole()->site_id);
            } elseif ($posting->stage === 'SUPPLEMENT_DISPATCH') {
                $this->assertSame('-'.$qty, $movements->where('location_type', 'SITE')->sole()->qty_delta);
                $this->assertSame($qty, $movements->where('location_type', 'TRANSIT')->sole()->qty_delta);
            } else {
                $this->assertSame('-'.$qty, $movements->where('location_type', 'TRANSIT')->sole()->qty_delta);
                $this->assertSame($qty, $movements->where('location_type', 'SITE')->sole()->qty_delta);
                $this->assertSame($this->destination->id, $movements->where('location_type', 'SITE')->sole()->site_id);
                $this->assertSame($condition, $movements->where('location_type', 'SITE')->sole()->condition);
            }
        }
    }

    protected function beginDestinationCount(): StockCount
    {
        $result = app(BeginStockCount::class)->handle($this->actor, 'compensation-destination-count', [
            'site_id' => $this->destination->id, 'expected_shift_id' => $this->destinationShift,
            'version' => Shift::query()->findOrFail($this->destinationShift)->version,
        ]);

        return StockCount::query()->findOrFail($result['document_id']);
    }

    /** @param list<string> $permissions */
    protected function operator(Site $site, array $permissions): User
    {
        $operator = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $operator->roles()->attach($role);
        $operator->sites()->attach($site);

        return $operator;
    }

    protected function forbidden(Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected endpoint authorization to reject the operation.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    protected function invalid(Closure $action): void
    {
        try {
            $action();
            $this->fail('Expected compensation input validation to fail.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}

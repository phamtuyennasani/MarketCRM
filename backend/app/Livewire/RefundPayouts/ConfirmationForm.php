<?php

namespace App\Livewire\RefundPayouts;

use App\Livewire\Concerns\RequiresFieldApp;
use App\Modules\Identity\Access;
use App\Modules\Payments\Refunds\Actions\CancelPayoutIntent;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

/** Confirmation describes physical delivery against one previously saved intent, never a new handover. */
class ConfirmationForm extends RefundCommandForm
{
    use RequiresFieldApp;

    #[Locked]
    public string $intentId;

    #[Locked]
    public string $obligationId;

    #[Locked]
    public int $expectedVersion;

    #[Locked]
    public string $decision;

    #[Locked]
    public ?string $deliveryReference = null;

    public function mount(string $intent, string $decision): void
    {
        abort_unless(in_array($decision, ['confirm', 'cancel'], true), 404);
        $entry = app(RefundQuery::class)->intentForCrm(auth()->user(), $intent);
        $this->decision = $decision;
        $this->intentId = $entry['id'];
        $this->obligationId = $entry['obligation_id'];
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->deliveryReference = $entry['delivery_reference'] ?? null;
        $this->form = ['amount' => $entry['amount'], 'confirmed_delivered' => false, 'remainder_not_delivered' => false,
            'remainder_reason' => '', 'confirmed_not_delivered' => false, 'reason' => ''];
    }

    protected function operation(): string
    {
        return $this->decision === 'confirm' ? RefundCommandResult::POST : RefundCommandResult::CANCEL;
    }

    protected function input(): array
    {
        if ($this->decision === 'cancel') {
            return PayoutCancellationData::from(['schema' => 1, 'payout_intent_id' => $this->intentId,
                'expected_version' => $this->expectedVersion, 'confirmed_not_delivered' => $this->form['confirmed_not_delivered'] ?? false,
                'reason' => $this->form['reason'] ?? ''])->payload();
        }
        app(Access::class)->authorize(auth()->user(), 'customers.view', $this->siteId);

        return PayoutConfirmationData::from(['schema' => 1, 'obligation_id' => $this->obligationId, 'payout_intent_id' => $this->intentId,
            'expected_version' => $this->expectedVersion, 'amount' => $this->form['amount'] ?? '', 'method' => 'CASH',
            'delivery_reference' => $this->deliveryReference, 'confirmed_delivered' => $this->form['confirmed_delivered'] ?? false,
            'remainder_not_delivered' => $this->form['remainder_not_delivered'] ?? false,
            'remainder_reason' => ($this->form['remainder_reason'] ?? '') === '' ? null : $this->form['remainder_reason']])->payload();
    }

    protected function previewInput(array $input): array
    {
        $entry = app(RefundQuery::class)->intent(auth()->user(), $this->obligationId, $this->intentId);
        if ($entry['status'] !== 'PENDING_CONFIRMATION' || $entry['version'] !== $this->expectedVersion) {
            throw new DomainError('REFUND_INTENT_CHANGED', 'Lần giao tiền đã được xử lý. Giữ căn cứ và tra kết quả hiện tại.', 409);
        }
        if (! $entry['permissions'][$this->decision]) {
            throw new DomainError('REFUND_CONFIRMATION_FORBIDDEN', 'Không có quyền xác nhận thao tác này đối với lần giao tiền đã chọn.', 403);
        }
        if ($this->decision === 'confirm') {
            $actual = BigInteger::of($input['amount']);
            $reserved = BigInteger::of($entry['amount']);
            if ($actual->isGreaterThan($reserved)) {
                throw new DomainError('REFUND_ACTUAL_AMOUNT_INVALID', 'Số thực giao không được vượt số đã dành của lần chi.', 422);
            }
            if ($actual->isLessThan($reserved) !== $input['remainder_not_delivered']) {
                throw new DomainError('REFUND_REMAINDER_CONFIRMATION_REQUIRED', 'Khi giao một phần, cần xác minh phần còn lại chưa giao và ghi căn cứ.', 422);
            }
        }

        return ['physical_confirmation' => ['decision' => $this->decision, 'intent_code' => $entry['code'], 'intent_amount' => $entry['amount'],
            'actual_amount' => $this->decision === 'confirm' ? $input['amount'] : null,
            'recipient' => $entry['recipient'], 'reason' => $input['reason'] ?? $input['remainder_reason'] ?? null,
            'remainder_not_delivered' => $input['remainder_not_delivered'] ?? false]];
    }

    protected function execute(string $key, array $input): array
    {
        return $this->decision === 'confirm' ? app(PostRefundPayout::class)->handle(auth()->user(), $key, $input)
            : app(CancelPayoutIntent::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.refund-payouts.confirmation-form', ['entry' => app(RefundQuery::class)
            ->intent(auth()->user(), $this->obligationId, $this->intentId), 'parties' => $this->previewParties()])->layout('layouts::app');
    }
}

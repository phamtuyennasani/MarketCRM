<?php

namespace App\Livewire\SettlementCorrections;

use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use App\Modules\Payments\Corrections\Data\CorrectionRejectionData;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class DecisionForm extends CommandForm
{
    #[Locked]
    public string $correctionId;

    #[Locked]
    public string $decision;

    #[Locked]
    public int $expectedVersion;

    #[Locked]
    public int $expectedSourceVersion;

    public function mount(string $correction, string $decision): void
    {
        abort_unless(in_array($decision, ['approve', 'reject'], true), 404);
        $this->correctionId = $correction;
        $this->decision = $decision;
        $entry = app(SettlementCorrectionQuery::class)->show(auth()->user(), $correction);
        $this->siteId = $entry['site_id'];
        $this->expectedVersion = $entry['version'];
        $this->expectedSourceVersion = $entry['source_version'];
        $this->expectedShiftId = $this->openShiftId();
        $this->form = ['reason' => ''];
    }

    public function refreshSource(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra kết quả đang chờ trước khi đọc ca mới.');
        $this->expectedShiftId = $this->openShiftId();
        $this->confirmedInput = $this->preview = [];
        $this->requestKey = '';
    }

    protected function operation(): string
    {
        return $this->decision === 'approve' ? ApproveSettlementCorrection::OPERATION : RejectSettlementCorrection::OPERATION;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'payments.correct', $this->siteId);
        if ($this->decision === 'reject') {
            return CorrectionRejectionData::from(['schema' => 1, 'correction_id' => $this->correctionId,
                'expected_version' => $this->expectedVersion, 'reason' => $this->form['reason'] ?? ''])->payload();
        }
        if ($this->expectedShiftId === null) {
            throw new DomainError('SHIFT_NOT_OPEN', 'Chưa có ca tiền đang mở. Yêu cầu sửa vẫn được giữ.');
        }

        return ['schema' => 1, 'correction_id' => $this->correctionId, 'expected_version' => $this->expectedVersion,
            'expected_source_version' => $this->expectedSourceVersion, 'expected_shift_id' => $this->expectedShiftId];
    }

    protected function previewInput(array $input): array
    {
        if ($this->decision === 'approve') {
            return app(PreviewCorrectionApproval::class)->handle(auth()->user(), $input);
        }
        $entry = app(SettlementCorrectionQuery::class)->show(auth()->user(), $this->correctionId);
        if ($entry['status'] !== 'PENDING_APPROVAL' || $entry['version'] !== $this->expectedVersion) {
            throw new DomainError('CORRECTION_STATE_INVALID', 'Yêu cầu không còn chờ xử lý ở phiên bản đã chọn.');
        }

        return ['rejection_reason' => $input['reason']];
    }

    protected function execute(string $key, array $input): array
    {
        return $this->decision === 'approve'
            ? app(ApproveSettlementCorrection::class)->handle(auth()->user(), $key, $input)
            : app(RejectSettlementCorrection::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.settlement-corrections.decision-form', ['entry' => app(SettlementCorrectionQuery::class)
            ->show(auth()->user(), $this->correctionId), 'parties' => $this->previewParties()])->layout('layouts::app');
    }
}

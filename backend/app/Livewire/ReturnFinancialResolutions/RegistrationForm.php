<?php

namespace App\Livewire\ReturnFinancialResolutions;

use App\Livewire\RefundPayouts\RefundCommandForm;
use App\Modules\Identity\Access;
use App\Modules\Payments\Refunds\Actions\RegisterReturnResolution;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

class RegistrationForm extends RefundCommandForm
{
    #[Locked]
    public string $sourceKind;

    #[Locked]
    public string $sourceId;

    #[Locked]
    public int $expectedSourceVersion;

    #[Locked]
    public string $expectedSourceFingerprint;

    public function mount(string $source, string $kind): void
    {
        abort_unless(in_array($kind, ['RETURN', 'VOID'], true), 404);
        $this->sourceKind = $kind;
        $this->sourceId = $source;
        $entry = app(RefundQuery::class)->registration(auth()->user(), $kind, $source);
        $this->siteId = $entry['site_id'];
        $this->expectedSourceVersion = $entry['source_version'];
        $this->expectedSourceFingerprint = $entry['source_fingerprint'];
        $this->expectedShiftId = $this->openShiftId();
        $this->form = ['reason' => ''];
    }

    public function refreshSource(): void
    {
        $this->assertReadAccess();
        $this->assertSite();
        abort_if($this->pending, 409, 'Tra yêu cầu đang chờ trước khi đọc lại nguồn.');
        $entry = app(RefundQuery::class)->registration(auth()->user(), $this->sourceKind, $this->sourceId);
        $this->expectedSourceVersion = $entry['source_version'];
        $this->expectedSourceFingerprint = $entry['source_fingerprint'];
        $this->expectedShiftId = $this->openShiftId();
        $this->confirmedInput = $this->preview = [];
        $this->requestKey = '';
    }

    protected function operation(): string
    {
        return RefundCommandResult::REGISTER;
    }

    protected function input(): array
    {
        app(Access::class)->authorize(auth()->user(), 'refund.approve', $this->siteId);
        app(Access::class)->authorize(auth()->user(), 'sales.view', $this->siteId);
        if ($this->expectedShiftId === null) {
            throw new DomainError('SHIFT_NOT_OPEN', 'Cần ca tiền đang mở để lập hồ sơ tài chính từ nguồn cũ.');
        }

        return ReturnRegistrationData::from(['schema' => 1, 'source_kind' => $this->sourceKind, 'source_id' => $this->sourceId,
            'expected_source_version' => $this->expectedSourceVersion, 'expected_source_fingerprint' => $this->expectedSourceFingerprint,
            'expected_shift_id' => $this->expectedShiftId, 'reason' => $this->form['reason'] ?? ''])->payload();
    }

    protected function previewInput(array $input): array
    {
        $entry = app(RefundQuery::class)->registration(auth()->user(), $this->sourceKind, $this->sourceId);
        if ($entry['resolution_id'] !== null) {
            throw new DomainError('RETURN_RESOLUTION_EXISTS', 'Nguồn đã có hồ sơ tài chính. Mở hồ sơ hiện có để xử lý.', 409);
        }
        if ($entry['source_version'] !== $this->expectedSourceVersion || ! hash_equals($entry['source_fingerprint'], $this->expectedSourceFingerprint)) {
            throw new DomainError('RETURN_SOURCE_CHANGED', 'Nguồn đã thay đổi. Đọc lại nguồn trước khi lập hồ sơ.', 409);
        }

        return ['registration' => ['source_kind' => $this->sourceKind, 'return_value' => $entry['return_value'], 'reason' => $input['reason']]];
    }

    protected function execute(string $key, array $input): array
    {
        return app(RegisterReturnResolution::class)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();

        return view('livewire.return-financial-resolutions.registration-form', ['entry' => app(RefundQuery::class)
            ->registration(auth()->user(), $this->sourceKind, $this->sourceId)])->layout('layouts::app');
    }
}

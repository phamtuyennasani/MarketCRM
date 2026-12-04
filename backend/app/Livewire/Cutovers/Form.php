<?php

declare(strict_types=1);

namespace App\Livewire\Cutovers;

use App\Livewire\Payments\FinancialCommandForm;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\Cutover\Data\ActivateCutoverData;
use App\Modules\Payments\Cutover\Data\FreezeLegacyData;
use App\Modules\Payments\Cutover\Data\PrepareCutoverData;
use App\Modules\Payments\Cutover\Queries\CutoverQuery;
use App\Support\Http\FormSiteSelection;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class Form extends FinancialCommandForm
{
    #[Locked]
    public string $decision;

    #[Locked]
    public ?string $batchId = null;

    /** @var array<string,mixed> */
    #[Locked]
    public array $context = [];

    public function mount(string $decision, ?string $batch = null): void
    {
        abort_unless(in_array($decision, ['prepare', 'freeze', 'activate'], true), 404);
        $this->decision = $decision;
        $this->batchId = $batch;
        if ($decision === 'prepare') {
            $sites = FormSiteSelection::sites(auth()->user(), ['payments.cutover.manage']);
            abort_if($sites->isEmpty(), 403);
            $this->siteId = FormSiteSelection::resolve($sites);
        } else {
            abort_if($batch === null, 404);
            $this->context = app(CutoverQuery::class)->show(auth()->user(), $batch);
            $this->siteId = $this->context['site_id'];
        }
        $this->assertReadAccess();
        $this->form = ['code' => '', 'proposed_cutoff_at' => '', 'source_note' => '', 'effective_business_period_id' => ''];
    }

    protected function operation(): string
    {
        return 'payments.cutover.'.$this->decision;
    }

    protected function assertReadAccess(): void
    {
        if ($this->siteId === '') {
            abort_if(FormSiteSelection::sites(auth()->user(), ['payments.cutover.manage'])->isEmpty(), 403);

            return;
        }
        app(Access::class)->authorize(auth()->user(), 'payments.cutover.manage', $this->siteId);
    }

    public function refreshContext(): void
    {
        $this->assertReadAccess();
        abort_if($this->pending, 409, 'Tra yêu cầu đang chờ trước khi đọc phiên mới.');
        if ($this->batchId !== null) {
            $this->context = app(CutoverQuery::class)->show(auth()->user(), $this->batchId);
        }
        $this->confirmedInput = [];
        $this->requestKey = '';
    }

    protected function input(): array
    {
        if ($this->decision === 'prepare') {
            $date = $this->form['proposed_cutoff_at'] ?? '';
            if ($date !== '') {
                Validator::make(['proposed_cutoff_at' => $date], ['proposed_cutoff_at' => ['required', 'date']])->validate();
            }

            return PrepareCutoverData::from(['site_id' => $this->siteId, 'code' => $this->form['code'],
                'proposed_cutoff_at' => $date === '' ? null : CarbonImmutable::parse($date, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'source_note' => $this->form['source_note']])->payload();
        }
        $input = ['site_id' => $this->siteId, 'cutover_batch_id' => $this->batchId,
            'expected_batch_version' => $this->context['version'], 'expected_setting_version' => $this->context['setting']['version'] ?? 0];
        if ($this->decision === 'freeze') {
            $basis = $this->context['freeze_candidate'];
            abort_if($basis === null, 422, 'Cần chốt ca kho cũ và đọc lại căn cứ trước khi khóa.');

            return FreezeLegacyData::from([...$input, 'legacy_shift_id' => $basis['shift_id'],
                'legacy_close_snapshot_id' => $basis['snapshot_id'], 'expected_basis_fingerprint' => $basis['fingerprint']])->payload();
        }

        return ActivateCutoverData::from([...$input, 'expected_basis_fingerprint' => $this->context['legacy_basis_fingerprint'],
            'effective_business_period_id' => $this->form['effective_business_period_id']])->payload();
    }

    protected function execute(string $key, array $input): array
    {
        $action = match ($this->decision) {
            'prepare' => PrepareCutover::class, 'freeze' => FreezeLegacy::class, default => ActivateCutover::class,
        };

        return app($action)->handle(auth()->user(), $key, $input);
    }

    public function render(): View
    {
        $this->assertReadAccess();
        $entry = $this->batchId === null ? null : app(CutoverQuery::class)->show(auth()->user(), $this->batchId);

        return view('livewire.cutovers.form', ['entry' => $entry, 'site' => $this->siteId === '' ? null : Site::query()->findOrFail($this->siteId),
            'creationSites' => FormSiteSelection::sites(auth()->user(), ['payments.cutover.manage'])])->layout('layouts::app');
    }
}

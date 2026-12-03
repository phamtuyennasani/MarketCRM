<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Livewire\FiltersSites;
use App\Models\AuditLog;
use App\Modules\Audit\FinancialAuditAccess;
use App\Modules\Audit\SecretRedactor;
use App\Modules\Identity\Access;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AuditPage extends Component
{
    use FiltersSites;

    public string $operation = '';

    public string $requestKey = '';

    public string $actorId = '';

    public string $documentId = '';

    #[Locked]
    public ?string $auditId = null;

    public function mount(?string $audit = null): void
    {
        $this->auditId = $audit;
    }

    public function applyFilters(): void
    {
        $this->validate(['operation' => ['nullable', 'string', 'max:100'], 'requestKey' => ['nullable', 'string', 'max:128'],
            'actorId' => ['nullable', 'uuid'], 'documentId' => ['nullable', 'uuid']]);
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $access->authorize($actor, 'identity.manage');
        // Audit before/after may include any business data. This screen is for
        // administrators retaining all corresponding reads at each site.
        $scope = $access->siteAccess($actor, activeOnly: false);
        $sites = $scope->sitesWith(['stock.view', 'sales.view', 'costs.view', 'suppliers.view', 'customers.view', 'reports.view',
            'goods-receipts.view', 'purchase-plans.view', 'transfers.view', 'shifts.view']);
        $siteId = strtolower($this->siteId);
        abort_if($siteId !== '' && ! $sites->contains('id', $siteId), 403);
        $query = AuditLog::query()->where(fn ($q) => $q->whereNull('site_id')->orWhereIn('site_id', $sites->modelKeys()));
        $entry = $this->auditId !== null ? (clone $query)->whereKey($this->auditId)->first() : null;
        abort_if($this->auditId !== null && $entry === null, $sites->isEmpty() && $scope->sites->isNotEmpty() ? 403 : 404);
        if ($entry !== null) {
            $payloadAllowed = $entry->getAttribute('site_id') !== null || str_starts_with($entry->getAttribute('operation'), 'identity.')
                || (str_starts_with($entry->getAttribute('operation'), 'catalog.') && collect(['catalog.manage', 'suppliers.manage', 'customers.manage'])->every(fn (string $permission) => $access->allows($actor, $permission)));
            $payloadAllowed = $payloadAllowed && app(FinancialAuditAccess::class)->mayRead($actor, $entry);
            foreach (['before_data', 'after_data'] as $field) {
                $entry->setAttribute($field, $payloadAllowed ? app(SecretRedactor::class)->redact($entry->getAttribute($field) ?? []) : ['restricted' => 'Nội dung nguồn ngoài quyền xem chi tiết hiện tại.']);
            }
        }
        $rows = $query->when($siteId !== '', fn ($q) => $q->where('site_id', $siteId))
            ->when($this->operation !== '', fn ($q) => $q->where('operation', $this->operation))
            ->when($this->requestKey !== '', fn ($q) => $q->where('request_key', $this->requestKey))
            ->when($this->actorId !== '', fn ($q) => $q->where('actor_user_id', $this->actorId))
            ->when($this->documentId !== '', fn ($q) => $q->where('document_id', $this->documentId))
            ->orderByDesc('recorded_at')->orderByDesc('id')->paginate(20);

        return view('livewire.reports.audit-page', ['rows' => $rows, 'entry' => $entry, 'sites' => $sites,
            'siteCodes' => $sites->pluck('code', 'id')])->layout('layouts::app');
    }
}

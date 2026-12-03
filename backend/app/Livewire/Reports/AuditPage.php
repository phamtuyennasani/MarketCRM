<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Models\AuditLog;
use App\Modules\Audit\FinancialAuditAccess;
use App\Modules\Audit\SecretRedactor;
use App\Modules\Identity\Access;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AuditPage extends Component
{
    use WithPagination;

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
        // administrators retaining all corresponding reads at the selected site.
        $sites = $access->sites($actor, false)->filter(fn ($site) => collect(['stock.view', 'sales.view', 'costs.view', 'suppliers.view', 'customers.view', 'reports.view', 'goods-receipts.view', 'purchase-plans.view', 'transfers.view', 'shifts.view'])
            ->every(fn (string $permission) => $access->allows($actor, $permission, $site->id)))->modelKeys();
        $query = AuditLog::query()->where(fn ($q) => $q->whereNull('site_id')->orWhereIn('site_id', $sites));
        if (session('crm.site_id')) {
            abort_unless(in_array(session('crm.site_id'), $sites, true), 403);
            $query->where('site_id', session('crm.site_id'));
        }
        $entry = $this->auditId ? (clone $query)->whereKey($this->auditId)->firstOrFail() : null;
        if ($entry !== null) {
            $payloadAllowed = $entry->getAttribute('site_id') !== null || str_starts_with($entry->getAttribute('operation'), 'identity.')
                || (str_starts_with($entry->getAttribute('operation'), 'catalog.') && collect(['catalog.manage', 'suppliers.manage', 'customers.manage'])->every(fn (string $permission) => $access->allows($actor, $permission)));
            $payloadAllowed = $payloadAllowed && app(FinancialAuditAccess::class)->mayRead($actor, $entry);
            foreach (['before_data', 'after_data'] as $field) {
                $entry->setAttribute($field, $payloadAllowed ? app(SecretRedactor::class)->redact($entry->getAttribute($field) ?? []) : ['restricted' => 'Nội dung nguồn ngoài quyền xem chi tiết hiện tại.']);
            }
        }
        $rows = $query->when($this->operation !== '', fn ($q) => $q->where('operation', $this->operation))
            ->when($this->requestKey !== '', fn ($q) => $q->where('request_key', $this->requestKey))
            ->when($this->actorId !== '', fn ($q) => $q->where('actor_user_id', $this->actorId))
            ->when($this->documentId !== '', fn ($q) => $q->where('document_id', $this->documentId))
            ->orderByDesc('recorded_at')->orderByDesc('id')->paginate(20);

        return view('livewire.reports.audit-page', ['rows' => $rows, 'entry' => $entry])->layout('layouts::app');
    }
}

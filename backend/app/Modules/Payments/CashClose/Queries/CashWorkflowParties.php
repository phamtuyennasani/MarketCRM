<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Queries;

use App\Models\User;
use App\Modules\Identity\Access;

final class CashWorkflowParties
{
    public function __construct(private CashWorkflowReadAccess $reads, private Access $access) {}

    /** A bounded current site staff picker for an authorized cash operator; no email or global user list.
     * @return list<array{id:string,name:string}>
     */
    public function choices(User $actor, string $siteId, string $permission, ?string $operatorPermission = null): array
    {
        $this->reads->full($actor, $siteId);
        $this->access->authorize($actor, $operatorPermission ?? $permission, $siteId);

        return $this->staff($siteId, $permission);
    }

    /** The responsible employee need not hold cash-operation permissions.
     * @return list<array{id:string,name:string}>
     */
    public function responsible(User $actor, string $siteId): array
    {
        $this->reads->full($actor, $siteId);
        $this->access->authorize($actor, 'cash.handover.resolve', $siteId);

        return $this->staff($siteId, null);
    }

    /** @return list<array{id:string,name:string}> */
    private function staff(string $siteId, ?string $permission): array
    {
        $rows = [];
        foreach (User::query()->where('is_active', true)->whereHas('sites', fn ($q) => $q->whereKey($siteId))
            ->orderBy('name')->orderBy('id')->limit(100)->get(['id', 'name']) as $person) {
            if ($permission === null || $this->access->allows($person, $permission, $siteId)) {
                $rows[] = ['id' => $person->id, 'name' => $person->name];
            }
        }

        return $rows;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Queries;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use Illuminate\Auth\Access\AuthorizationException;

/** A related-document right never grants a wallet or site-wide debt view. */
final class CashWorkflowReadAccess
{
    public function __construct(private PaymentRuntime $runtime, private Access $access) {}

    public function full(User $actor, string $siteId): void
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'cash.view', $siteId);
    }

    public function isFull(User $actor, string $siteId): bool
    {
        $this->runtime->assertFull();

        return $this->access->allows($actor, 'cash.view', $siteId);
    }

    public function relatedList(User $actor, string $siteId, string $permission): bool
    {
        if ($this->isFull($actor, $siteId)) {
            return true;
        }
        $this->access->authorize($actor, $permission, $siteId);

        return false;
    }

    /** @param list<string|null> $parties */
    public function related(User $actor, string $siteId, string $permission, array $parties): bool
    {
        $full = $this->relatedList($actor, $siteId, $permission);
        if (! $full && ! in_array($actor->id, $parties, true)) {
            throw new AuthorizationException('Bạn không có quyền xem phần giao nhận tiền này tại điểm.');
        }

        return $full;
    }
}

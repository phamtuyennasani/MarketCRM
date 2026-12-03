<?php

declare(strict_types=1);

namespace App\Modules\Cash;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use Illuminate\Auth\Access\AuthorizationException;

final class CashAccess
{
    public function __construct(private Access $access, private PaymentRuntime $runtime) {}

    public function assertFull(): void
    {
        $this->runtime->assertFull();
    }

    public function authorize(User $actor, string $permission, string $siteId): void
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, $permission, $siteId);
    }

    /** @param list<string> $siteIds */
    public function authorizeSites(User $actor, string $permission, array $siteIds): void
    {
        $this->runtime->assertFull();
        $this->access->authorizeSites($actor, $permission, $siteIds);
    }

    public function result(User $actor, string $siteId, string $writePermission): void
    {
        $this->runtime->assertFull();
        // A funding/session result contains the aggregate wallet balance.
        // Write permission alone never grants access to those stored totals.
        if ($writePermission !== 'cash.sources.confirm') {
            $this->access->authorize($actor, 'cash.view', $siteId);

            return;
        }
        // The confirmation receipt returns only this actor's known input;
        // CommandRunner/lookup independently enforce the original owner.
        if (! $this->access->allows($actor, 'cash.view', $siteId) && ! $this->access->allows($actor, $writePermission, $siteId)) {
            throw new AuthorizationException('Bạn không còn quyền xem kết quả quỹ tại điểm này.');
        }
    }
}

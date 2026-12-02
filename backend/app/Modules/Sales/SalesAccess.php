<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Models\Sale;
use App\Models\User;
use App\Modules\Identity\Access;

final class SalesAccess
{
    public function __construct(private Access $access) {}

    public function site(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'sales.view', $siteId);
    }

    public function sale(User $actor, Sale $sale): void
    {
        $this->site($actor, $sale->site_id);
    }
}

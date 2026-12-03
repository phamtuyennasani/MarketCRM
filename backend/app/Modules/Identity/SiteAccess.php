<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;

/** Current grants for building site and permission choices in one view. */
final readonly class SiteAccess
{
    /** @var array<string, true> */
    private array $assigned;

    /**
     * @param  Collection<int, Site>  $sites
     * @param  list<string>  $global
     * @param  list<string>  $scoped
     */
    public function __construct(public Collection $sites, private array $global, private array $scoped)
    {
        $this->assigned = array_fill_keys($sites->modelKeys(), true);
    }

    public function allows(string $permission, ?string $siteId = null): bool
    {
        return in_array($permission, $this->global, true)
            || ($siteId !== null && isset($this->assigned[$siteId]) && in_array($permission, $this->scoped, true));
    }

    /**
     * @param  list<string>  $requirements
     * @return Collection<int, Site>
     */
    public function sitesWith(array $requirements): Collection
    {
        // Roles are account-wide. Every assigned site has the same scoped grants.
        $allowed = array_diff($requirements, $this->global, $this->scoped) === [];

        return $allowed ? $this->sites : new Collection;
    }

    /** @return array{global: list<string>, sites: array<string, list<string>>} */
    public function permissions(): array
    {
        return ['global' => $this->global, 'sites' => array_fill_keys(array_keys($this->assigned), $this->scoped)];
    }
}

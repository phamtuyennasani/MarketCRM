<?php

namespace App\Livewire\Catalog;

use App\Models\User;
use App\Modules\Catalog\CatalogKind;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class CatalogComponent extends Component
{
    protected const string KIND = '';

    #[Locked]
    public ?string $commandSiteId = null;

    protected function kind(): CatalogKind
    {
        return CatalogKind::from(static::KIND);
    }

    protected function actor(): User
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    protected function siteId(): ?string
    {
        return $this->commandSiteId;
    }
}

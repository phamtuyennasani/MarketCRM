<?php

namespace App\Livewire\Catalog;

use App\Models\User;
use App\Modules\Catalog\CatalogAccess;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Identity\Access;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

abstract class CatalogComponent extends Component
{
    protected const string KIND = '';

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
        $siteId = session('crm.site_id');
        Validator::make(['site_id' => $siteId], ['site_id' => ['nullable', 'uuid']])->validate();

        return $siteId;
    }

    protected function waitingForSite(): bool
    {
        if ($this->siteId() !== null || app(CatalogAccess::class)->canManage($this->actor(), $this->kind())) {
            return false;
        }
        $access = app(Access::class);
        abort_unless($access->sites($this->actor())->contains(fn ($site) => $access->allows($this->actor(), $this->kind()->viewPermission(), $site->id)), 403);

        return true;
    }
}

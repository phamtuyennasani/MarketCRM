<?php

namespace App\Livewire\Context;

use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SiteSwitcher extends Component
{
    public string $siteId = '';

    public function mount(): void
    {
        $sites = app(Access::class)->sites(auth()->user());
        $selected = session('crm.site_id');
        if ($selected && $sites->contains('id', $selected)) {
            $this->siteId = $selected;
        } elseif ($sites->count() === 1) {
            $this->siteId = $sites->first()->id;
            session(['crm.site_id' => $this->siteId]);
        } else {
            session()->forget('crm.site_id');
        }
    }

    public function selectSite(): void
    {
        $sites = app(Access::class)->sites(auth()->user());
        if (! $sites->contains('id', $this->siteId)) {
            throw new AuthorizationException('Bạn không được phân công tại điểm bán này.');
        }
        session(['crm.site_id' => $this->siteId]);
        $referer = request()->headers->get('referer', '');
        $path = parse_url($referer, PHP_URL_PATH);
        $destination = parse_url($referer, PHP_URL_HOST) === request()->getHost()
            && is_string($path) && str_starts_with($path, '/crm/')
            ? $path : route('dashboard');
        $this->redirect($destination, navigate: true);
    }

    public function render(): View
    {
        $sites = app(Access::class)->sites(auth()->user());
        if (session('crm.site_id') && ! $sites->contains('id', session('crm.site_id'))) {
            session()->forget('crm.site_id');
            $this->siteId = '';
        }

        return view('livewire.context.site-switcher', ['sites' => $sites]);
    }
}

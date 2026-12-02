<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActiveAccount;
use App\Livewire\Context\OperatingContext;
use App\Livewire\Context\SiteSwitcher;
use App\Modules\Identity\Events\AccountAccessRevoked;
use App\Modules\Identity\Events\DeviceRevoked;
use App\Modules\Inventory\Sources\StockSourceRegistry;
use App\Modules\Notifications\Gateways\DisabledPushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\Listeners\RevokeNotificationInstallations;
use App\Modules\Notifications\Sources\SourceRegistry;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class CrmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SourceRegistry::class);
        $this->app->singleton(StockSourceRegistry::class);
        $this->app->bind(PushGateway::class, DisabledPushGateway::class);
    }

    public function boot(): void
    {
        Livewire::component('context.site-switcher', SiteSwitcher::class);
        Livewire::component('context.operating-context', OperatingContext::class);
        Livewire::addPersistentMiddleware([AuthenticateSession::class, EnsureActiveAccount::class]);
        Event::listen(DeviceRevoked::class, [RevokeNotificationInstallations::class, 'device']);
        Event::listen(AccountAccessRevoked::class, [RevokeNotificationInstallations::class, 'account']);
    }
}

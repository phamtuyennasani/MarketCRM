<?php

namespace App\Providers;

use App\Modules\Identity\Access;
use App\Modules\Identity\Events\AccountAccessRevoked;
use App\Modules\Identity\Events\DeviceRevoked;
use App\Modules\Inventory\Sources\StockSourceRegistry;
use App\Modules\Notifications\Gateways\DisabledPushGateway;
use App\Modules\Notifications\Gateways\FcmHttpV1PushGateway;
use App\Modules\Notifications\Gateways\PushGateway;
use App\Modules\Notifications\Listeners\RevokeNotificationInstallations;
use App\Modules\Notifications\Sources\AnnouncementSourceResolver;
use App\Modules\Notifications\Sources\SourceRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class CrmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SourceRegistry::class);
        $this->app->singleton(StockSourceRegistry::class);
        $this->app->bind(PushGateway::class, static function (Application $app): PushGateway {
            $config = $app->make('config');
            $enabled = (bool) $config->get('notifications.push_enabled', false);
            $driver = (string) $config->get('notifications.push_driver', 'disabled');
            if ($enabled && $driver === 'fcm') {
                return $app->make(FcmHttpV1PushGateway::class);
            }

            return $app->make(DisabledPushGateway::class);
        });
    }

    public function boot(): void
    {
        $this->app->make(SourceRegistry::class)->register(
            AnnouncementSourceResolver::TYPE,
            new AnnouncementSourceResolver($this->app->make(Access::class)),
        );
        Event::listen(DeviceRevoked::class, [RevokeNotificationInstallations::class, 'device']);
        Event::listen(AccountAccessRevoked::class, [RevokeNotificationInstallations::class, 'account']);
    }
}

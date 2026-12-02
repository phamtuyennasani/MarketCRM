<?php

namespace App\Providers;

use App\Modules\Identity\Access;
use App\Modules\Inventory\Notifications\InventoryNotificationSourceResolver;
use App\Modules\Inventory\Notifications\StockCountNotifications;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Modules\Purchasing\Notifications\PurchasingSourceResolver;
use App\Modules\Transfers\Notifications\TransferNotifications;
use App\Modules\Transfers\Notifications\TransferSourceResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $sources = $this->app->make(SourceRegistry::class);
        foreach ([PurchasingNotifications::SENT, PurchasingNotifications::COMPLETED, PurchasingNotifications::DISCREPANCY] as $type) {
            $sources->register($type, new PurchasingSourceResolver($type, $this->app->make(Access::class)));
        }
        foreach ([StockCountNotifications::SUBMITTED, StockCountNotifications::APPROVED, StockCountNotifications::RETURNED, StockCountNotifications::CLOSED] as $type) {
            $sources->register($type, new InventoryNotificationSourceResolver($type, $this->app->make(Access::class)));
        }
        foreach ([TransferNotifications::DISPATCHED, TransferNotifications::RECEIVED, TransferNotifications::DISCREPANCY] as $type) {
            $sources->register($type, new TransferSourceResolver($type, $this->app->make(Access::class)));
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

<?php

namespace App\Providers;

use App\Modules\Identity\Access;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\InventoryNotificationSourceResolver;
use App\Modules\Inventory\Notifications\StockCountNotifications;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Purchasing\Notifications\PurchasingNotifications;
use App\Modules\Purchasing\Notifications\PurchasingSourceResolver;
use App\Modules\Sales\Notifications\SaleNotifications;
use App\Modules\Sales\Notifications\SaleSourceResolver;
use App\Modules\Transfers\Notifications\TransferCompensationNotifications;
use App\Modules\Transfers\Notifications\TransferCompensationSourceResolver;
use App\Modules\Transfers\Notifications\TransferNotifications;
use App\Modules\Transfers\Notifications\TransferReturnNotifications;
use App\Modules\Transfers\Notifications\TransferReturnSourceResolver;
use App\Modules\Transfers\Notifications\TransferSourceResolver;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Modules\Transfers\Services\TransferLineState;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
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
        $this->configureRateLimiting();
        $sources = $this->app->make(SourceRegistry::class);
        $sources->register(CostReminderSourceResolver::TYPE, $this->app->make(CostReminderSourceResolver::class));
        foreach ([PurchasingNotifications::SENT, PurchasingNotifications::COMPLETED, PurchasingNotifications::DISCREPANCY] as $type) {
            $sources->register($type, new PurchasingSourceResolver($type, $this->app->make(Access::class)));
        }
        foreach ([StockCountNotifications::SUBMITTED, StockCountNotifications::APPROVED, StockCountNotifications::RETURNED, StockCountNotifications::CLOSED] as $type) {
            $sources->register($type, new InventoryNotificationSourceResolver($type, $this->app->make(Access::class)));
        }
        $sources->register(SaleNotifications::POSTED, new SaleSourceResolver($this->app->make(Access::class)));
        foreach ([TransferNotifications::DISPATCHED, TransferNotifications::RECEIVED, TransferNotifications::DISCREPANCY] as $type) {
            $sources->register($type, new TransferSourceResolver($type, $this->app->make(Access::class)));
        }
        foreach ([TransferReturnNotifications::REQUESTED, TransferReturnNotifications::RECEIVED, TransferReturnNotifications::CONFIRMED, TransferReturnNotifications::CLOSED] as $type) {
            $sources->register($type, new TransferReturnSourceResolver($type, $this->app->make(Access::class), $this->app->make(TransferLineState::class)));
        }
        foreach ([TransferCompensationNotifications::CREATED, TransferCompensationNotifications::CONFIRMED, TransferCompensationNotifications::POSTED, TransferCompensationNotifications::CANCELLED] as $type) {
            $sources->register($type, new TransferCompensationSourceResolver($type, $this->app->make(Access::class), $this->app->make(TransferCompensationFacts::class)));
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

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $identifier = $request->input('username', $request->input('email'));
            $throttleKey = Str::transliterate(Str::lower(is_string($identifier) ? trim($identifier) : '').'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}

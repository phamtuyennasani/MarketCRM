<?php

namespace App\Providers;

use App\Support\Clock\BusinessCalendar;
use App\Support\Clock\Clock;
use App\Support\Clock\SystemClock;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->bind(BusinessCalendar::class, fn ($app) => new BusinessCalendar(
            $app->make(Clock::class),
            $app['config']->get('crm.business_timezone'),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom([
            database_path('migrations/core'),
            database_path('migrations/payments'),
        ]);

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (in_array($event->command, ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe'], true)) {
                app(TestDatabaseGuard::class)->assertSafe($event->input->getOption('database'));
            }
        });
    }
}

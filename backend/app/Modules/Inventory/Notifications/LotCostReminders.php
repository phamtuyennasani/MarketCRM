<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Notifications;

use App\Models\NotificationEvent;
use App\Models\User;
use App\Modules\Inventory\Services\OverdueLotCosts;
use App\Modules\Notifications\Actions\RecordNotificationEvent;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use LogicException;

/** One durable daily aggregate for each currently authorized recipient. */
final class LotCostReminders
{
    public function __construct(private OverdueLotCosts $costs, private RecordNotificationEvent $events, private Clock $clock) {}

    /** @return array{created:int,existing:int,skipped:int} */
    public function run(): array
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Cost reminders own their per-recipient transaction.');
        }
        $counts = ['created' => 0, 'existing' => 0, 'skipped' => 0];
        foreach (User::query()->where('is_active', true)->orderBy('id')->cursor() as $candidate) {
            $outcome = DB::transaction(function () use ($candidate): string {
                // Concurrent scheduler processes serialize this recipient/day.
                // The event-key unique constraint remains the durable backstop.
                $user = User::query()->whereKey($candidate->id)->where('is_active', true)->lockForUpdate()->first();
                if ($user === null) {
                    return 'skipped';
                }
                $sites = $this->costs->siteIds($user);
                if ($sites === [] || ! $this->costs->hasOverdue($user, $sites)) {
                    return 'skipped';
                }
                $timezone = new DateTimeZone(CostReminderSourceResolver::TIMEZONE);
                $date = $this->clock->now()->setTimezone($timezone)->format('Y-m-d');
                $key = CostReminderSourceResolver::eventKey($user->id, $date);
                if (NotificationEvent::query()->where('event_key', $key)->exists()) {
                    // Keep the original scope/recipient snapshot. Re-recording
                    // a changed list under this key would conflict with its hash.
                    return 'existing';
                }
                $endOfDay = (new DateTimeImmutable($date.' 00:00:00', $timezone))->modify('+1 day');
                $this->events->record($key, CostReminderSourceResolver::TYPE, 'cost',
                    CostReminderSourceResolver::reference($user->id, $date, $sites), $sites, recipientIds: [$user->id], expiresAt: $endOfDay);

                return 'created';
            }, 3);
            $counts[$outcome]++;
        }

        return $counts;
    }
}

<?php

namespace Tests\Feature\Core\CostReminders;

use App\Models\NotificationEvent;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Inventory\Services\OverdueLotCosts;
use App\Modules\Notifications\Sources\SourceRegistry;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;

class ReminderTest extends CostReminderTestCase
{
    public function test_nt08_saved_due_day_includes_235959_and_daily_dedupe_uses_vietnam_date_not_the_overnight_shift_label(): void
    {
        $this->openingLots();
        $this->assertSame(['created' => 0, 'existing' => 0, 'skipped' => 1], app(LotCostReminders::class)->run());
        $this->assertSame(0, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
        config(['crm.supplier_cost_due_days' => 3]);
        $this->afterDue();
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
        $first = $this->reminderFor();
        $this->assertSame('cost', $first->category);
        $this->assertSame('2026-12-06', $first->source_ref['local_date']);
        $this->assertSame('2026-12-05T17:00:00.000000Z', $first->available_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertSame('2026-12-06T17:00:00.000000Z', $first->expires_at->utc()->format('Y-m-d\TH:i:s.u\Z'));
        $this->assertSame('2026-12-05', $this->lots[0]->fresh()->cost_due_date->format('Y-m-d'));
        $this->assertSame('2026-12-02', Shift::query()->findOrFail($this->shift)->period->start_date->format('Y-m-d'));
        $this->assertSame(1, app(LotCostReminders::class)->run()['existing']);
        $this->clock->advance('+23 hours 59 minutes 59 seconds');
        $this->assertSame(1, app(LotCostReminders::class)->run()['existing']);
        $this->assertSame(1, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
        $this->clock->advance('+1 second');
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
        $this->assertNotSame($first->id, $this->reminderFor()->id);
        $this->assertSame(2, NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->count());
        $this->assertFalse(app(SourceRegistry::class)->require(CostReminderSourceResolver::TYPE)->isDeliverable($first->source_ref));
    }

    public function test_recipients_need_current_view_or_manage_cost_permission_and_notifications_in_the_relevant_site(): void
    {
        $this->openingLots();
        $viewer = $this->recipient();
        $manager = $this->recipient(['costs.manage', 'notifications.view']);
        $this->recipient(['notifications.view']);
        $this->recipient(['costs.view']);
        $this->recipient(active: false);
        $this->recipient(site: Site::factory()->create());
        $this->afterDue();
        $this->assertSame(3, app(LotCostReminders::class)->run()['created']);
        $recipients = NotificationEvent::query()->where('type', CostReminderSourceResolver::TYPE)->get()->flatMap->recipient_ids->all();
        $this->assertEqualsCanonicalizing([$this->actor->id, $viewer->id, $manager->id], $recipients);
        foreach ([$this->actor, $viewer, $manager] as $user) {
            $this->assertSame([$user->id], $this->reminderFor($user)->recipient_ids);
        }
    }

    public function test_only_past_due_unknown_prices_are_eligible_and_a_known_zero_is_never_missing(): void
    {
        $this->openingLots([['due' => '2026-12-05'], ['due' => '2026-12-06'], ['due' => null],
            ['due' => '2026-12-05', 'cost' => '0'], ['due' => '2026-12-07']]);
        $this->afterDue();
        $this->assertSame([$this->lots[0]->id], app(OverdueLotCosts::class)->lotIds($this->actor));
        $this->assertSame('KNOWN', $this->lots[3]->fresh()->cost_status);
        $this->assertNotNull($this->lots[3]->fresh()->current_cost_version_id);
        $this->assertSame('0.0000', $this->lots[3]->fresh()->currentCostVersion->unit_cost);
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
    }

    public function test_ac08_a_sold_out_lot_remains_overdue_via_its_posted_origin_and_ledger(): void
    {
        $this->openingLots();
        $this->postSale($this->confirmed($this->input('2')), 'cost-reminder-sell-all');
        $this->assertSame('0.000', StockBalance::query()->sum('qty'));
        $this->afterDue();
        $this->assertSame([$this->lots[0]->id], app(OverdueLotCosts::class)->lotIds($this->actor));
        $this->assertSame(1, app(LotCostReminders::class)->run()['created']);
        $this->assertSame([$this->actor->id], $this->reminderFor()->recipient_ids);
    }

    public function test_a_lot_shared_with_another_site_and_transit_is_deduplicated_per_user_and_uses_its_original_saved_due_date(): void
    {
        $this->openingLots();
        $destination = Site::factory()->create();
        $this->actor->sites()->attach($destination);
        $this->openLotsAt($destination, [], 'destination');
        $destinationShift = app(OpenShift::class)->handle($this->actor, 'reminder-destination-shift', ['site_id' => $destination->id,
            'business_period_id' => Shift::query()->findOrFail($this->shift)->business_period_id])['document_id'];
        $created = app(CreateTransfer::class)->handle($this->actor, 'reminder-transfer', ['source_site_id' => $this->site->id,
            'destination_site_id' => $destination->id, 'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '2']]]);
        $transfer = Transfer::query()->findOrFail($created['document_id']);
        $dispatch = ['version' => $transfer->version, 'expected_shift_id' => $this->shift];
        $dispatch['preview_token'] = app(PreviewDispatch::class)->handle($this->actor, $transfer->id, $dispatch)['preview_token'];
        app(DispatchTransfer::class)->handle($this->actor, $transfer->id, 'reminder-dispatch', $dispatch);
        $transfer->refresh();
        $input = ['version' => $transfer->version, 'expected_shift_id' => $destinationShift, 'receipt_ref' => 'reminder-destination-one',
            'inspection_completed' => false, 'lines' => [['transfer_line_id' => $transfer->lines()->sole()->id, 'declared_qty' => '1',
                'allocations' => [['condition' => 'SELLABLE', 'qty' => '1']]]]];
        $input['preview_token'] = app(PreviewTransferReceipt::class)->handle($this->actor, $transfer->id, $input)['preview_token'];
        app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'reminder-receive-one', $input);
        $viewer = $this->recipient(site: $destination);
        $this->afterDue();
        $this->assertSame([$this->lots[0]->id], app(OverdueLotCosts::class)->lotIds($this->actor));
        $this->assertSame([$this->lots[0]->id], app(OverdueLotCosts::class)->lotIds($viewer));
        $this->assertSame(2, app(LotCostReminders::class)->run()['created']);
        $this->assertCount(2, $this->reminderFor()->site_ids);
        $this->assertSame([$viewer->id], $this->reminderFor($viewer)->recipient_ids);
        $this->assertSame('2026-12-05', $this->lots[0]->fresh()->cost_due_date->format('Y-m-d'));
    }

    public function test_a_digest_source_cannot_be_read_as_another_user_or_with_forged_scope_and_date(): void
    {
        $this->openingLots();
        $other = $this->recipient();
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        $resolver = app(SourceRegistry::class)->require(CostReminderSourceResolver::TYPE);
        $this->assertFalse($resolver->canView($other, $event->source_ref, $event->site_ids));
        foreach ([[...$event->source_ref, 'version' => 2], [...$event->source_ref, 'local_date' => '2026-02-30'],
            [...$event->source_ref, 'site_ids' => [$this->site->id, $this->site->id]]] as $reference) {
            $this->assertFalse($resolver->isDeliverable($reference));
        }
        $this->assertFalse($resolver->canView($this->actor, $event->source_ref, [Site::factory()->create()->id]));
    }
}

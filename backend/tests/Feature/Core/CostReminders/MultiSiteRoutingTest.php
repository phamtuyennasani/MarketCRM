<?php

namespace Tests\Feature\Core\CostReminders;

use App\Models\Lot;
use App\Models\Site;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Notifications\CostReminderSourceResolver;
use App\Modules\Inventory\Notifications\LotCostReminders;
use App\Modules\Inventory\Services\OverdueLotCosts;
use PHPUnit\Framework\Attributes\DataProvider;

class MultiSiteRoutingTest extends CostReminderTestCase
{
    public function test_digest_opens_the_authorized_site_with_an_overdue_lot_instead_of_the_first_empty_site(): void
    {
        [$empty, $overdue] = $this->routingSites();
        $this->openLotsAt($overdue, [['due' => '2026-12-05']], 'routing-only-b');
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        $snapshot = $event->getRawOriginal();
        $this->assertSame($empty->id, $event->source_ref['site_ids'][0]);
        $this->assertSame($overdue->id, app(OverdueLotCosts::class)->firstOverdueSiteId($this->actor, $event->site_ids));
        $description = app(CostReminderSourceResolver::class)->describe($this->actor, $event->source_ref, $event->site_ids);
        $this->assertSame('/crm/lot-costs?site_id='.$overdue->id, $description['route']);
        $this->assertSame(1, app(LotCostReminders::class)->run()['existing']);
        $this->assertSame($snapshot, $event->fresh()->getRawOriginal());
    }

    public function test_pricing_the_first_site_before_opening_the_digest_routes_to_the_remaining_overdue_site_then_resolves_without_a_link(): void
    {
        [$first, $second] = $this->routingSites();
        $firstLot = $this->openLotsAt($first, [['due' => '2026-12-05']], 'routing-a')[0];
        $secondLot = $this->openLotsAt($second, [['due' => '2026-12-05']], 'routing-b')[0];
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        $resolver = app(CostReminderSourceResolver::class);
        $this->assertSame('/crm/lot-costs?site_id='.$first->id, $resolver->describe($this->actor, $event->source_ref, $event->site_ids)['route']);
        $this->priceAt($firstLot, $first, 'routing-price-a');
        $this->assertSame('/crm/lot-costs?site_id='.$second->id, $resolver->describe($this->actor, $event->source_ref, $event->site_ids)['route']);
        $this->priceAt($secondLot, $second, 'routing-price-b');
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $description = $resolver->describe($this->actor, $event->source_ref, $event->site_ids);
        $this->assertNull($description['route']);
        $this->assertStringContainsString('hết hiệu lực', $description['body']);
        $this->assertSame($event->id, $this->reminderFor()->id);
    }

    /** @return array<string, array{string}> */
    public static function unavailableSites(): array
    {
        return ['assignment revoked' => ['assignment'], 'site stopped' => ['inactive']];
    }

    #[DataProvider('unavailableSites')]
    public function test_rechecking_current_scope_never_opens_an_overdue_site_after_access_or_operation_is_revoked(string $change): void
    {
        [$empty, $overdue] = $this->routingSites();
        $this->openLotsAt($overdue, [['due' => '2026-12-05']], 'routing-revoked-b');
        $this->afterDue();
        app(LotCostReminders::class)->run();
        $event = $this->reminderFor();
        if ($change === 'assignment') {
            $this->actor->sites()->detach($overdue);
        } else {
            $overdue->forceFill(['is_active' => false])->save();
        }
        $resolver = app(CostReminderSourceResolver::class);
        $this->assertTrue($resolver->canView($this->actor, $event->source_ref, $event->site_ids));
        $this->assertFalse($resolver->isActionable($event->source_ref));
        $this->assertNull(app(OverdueLotCosts::class)->firstOverdueSiteId($this->actor, $event->site_ids));
        $this->assertNull($resolver->describe($this->actor, $event->source_ref, $event->site_ids)['route']);
        $this->assertContains($empty->id, $event->source_ref['site_ids']);
        $this->assertContains($overdue->id, $event->source_ref['site_ids']);
    }

    /** @return array{Site, Site} */
    private function routingSites(): array
    {
        $first = Site::factory()->create(['id' => '00000000-0000-4000-8000-00000000000a']);
        $second = Site::factory()->create(['id' => '00000000-0000-4000-8000-00000000000b']);
        $this->actor->sites()->attach([$first->id, $second->id]);

        return [$first, $second];
    }

    private function priceAt(Lot $lot, Site $site, string $key): void
    {
        app(PostLotCostVersion::class)->handle($this->actor, $lot->id, $key, ['site_id' => $site->id,
            'version' => $lot->fresh()->version, 'unit_cost' => '0', 'reason' => 'Đã xác nhận giá trước khi mở nhắc giá.']);
    }
}

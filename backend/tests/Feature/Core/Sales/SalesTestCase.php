<?php

namespace Tests\Feature\Core\Sales;

use App\Models\Lot;
use App\Models\Product;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Decimal\Quantity;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Tests\Support\UsesCommittedTransferDatabase;
use Tests\Unit\Shared\FrozenClock;

abstract class SalesTestCase extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected User $actor;

    protected Site $site;

    protected Product $product;

    protected string $shift;

    /** @var list<Lot> */
    protected array $lots;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->site = Site::factory()->create();
        $this->actor->sites()->attach($this->site);
        $this->product = Product::factory()->create();
    }

    /** @param list<string> $quantities */
    protected function stock(array $quantities = ['8', '30']): void
    {
        $lines = [];
        $total = Quantity::of('0');
        foreach ($quantities as $index => $qty) {
            $lines[] = ['lot_code' => 'SALE-LOT-'.($index + 1), 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => $qty,
                'origin_received_at' => '2026-11-'.(20 + $index).'T01:00:00Z'];
            $total = $total->plus(Quantity::of($qty));
        }
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'sale-opening-save', ['site_id' => $this->site->id,
            'code' => 'SALE-OPENING', 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => $total->toString(), 'lines' => $lines]);
        app(PostOpeningBalance::class)->handle($this->actor, 'sale-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'sale-period-create', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'sale-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shift = app(OpenShift::class)->handle($this->actor, 'sale-shift-open', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];
        $this->lots = Lot::query()->orderBy('fifo_at')->orderBy('id')->get()->all();
    }

    /** @return array<string, mixed> */
    protected function input(string $qty = '12', string $price = '15000'): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'sale_kind' => 'RETAIL', 'customer_id' => null,
            'groups' => [['product_id' => $this->product->id, 'total_qty' => $qty, 'unit_price' => $price]]];
    }

    /** @param array<string, mixed>|null $input
     * @return array<string, mixed>
     */
    protected function confirmed(?array $input = null): array
    {
        $input ??= $this->input();

        return [...$input, 'preview_token' => app(PreviewSale::class)->handle($this->actor, $input)['preview_token']];
    }

    /** @param array<string, mixed>|null $input
     * @return array<string, mixed>
     */
    protected function postSale(?array $input = null, string $key = 'sale-first'): array
    {
        return app(PostSale::class)->handle($this->actor, $key, $input ?? $this->confirmed());
    }
}

<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\StockOnlyCashLifecycle;
use App\Modules\Payments\StockOnlyShiftOpening;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Legacy\LegacyCheckoutContextProvider;
use Tests\Support\Legacy\LegacyCustomerFinancialInitialization;
use Tests\Support\Legacy\LegacyPaymentInformation;
use Tests\Support\Legacy\LegacyReceiptGraphReader;
use Tests\Support\Legacy\LegacySaleReturnFinancialBridge;
use Tests\Support\Legacy\LegacyShiftModePolicy;
use Tests\Support\TestSchemaLifecycle;
use Tests\Unit\Shared\FrozenClock;

require dirname(__DIR__, 3).'/vendor/autoload.php';

try {
    $configuration = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('.env.testing');
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $configuration['connection'],
        'database.connections.mysql_report' => $configuration['report_connection'], 'payments.enabled' => false,
        'crm.test_databases' => $configuration['test_databases'], 'crm.test_hosts' => $configuration['test_hosts']]);
    DB::purge('mysql');
    DB::purge('mysql_report');
    // Only this historical-upgrade fixture boots the old warehouse schema.
    // The application itself always installs every module.
    $app->bind(PaymentInformation::class, LegacyPaymentInformation::class);
    $app->bind(CustomerFinancialInitialization::class, LegacyCustomerFinancialInitialization::class);
    $app->bind(CheckoutContextProvider::class, LegacyCheckoutContextProvider::class);
    $app->bind(SaleReturnFinancialBridge::class, LegacySaleReturnFinancialBridge::class);
    $app->bind(ShiftModePolicy::class, LegacyShiftModePolicy::class);
    $app->bind(ShiftCashOpening::class, StockOnlyShiftOpening::class);
    $app->bind(ShiftCashLifecycle::class, StockOnlyCashLifecycle::class);
    $app->bind(ReceiptGraphReader::class, LegacyReceiptGraphReader::class);
    app(TestDatabaseGuard::class)->assertSafe();
    if (Artisan::call('migrate:fresh', ['--path' => [database_path('migrations/core')], '--realpath' => true, '--force' => true]) !== 0) {
        throw new RuntimeException('Guarded core migration failed.');
    }
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
    (new PermissionSeeder)->run();
    $actor = User::factory()->create();
    $actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
    $customer = Customer::factory()->create(['code' => 'LEGACY-TWO-SITES']);
    $unknown = Customer::factory()->create(['code' => 'LEGACY-NOT-INITIALIZED']);
    $product = Product::factory()->create();
    $sites = [Site::factory()->create(['code' => 'UPGRADE-A']), Site::factory()->create(['code' => 'UPGRADE-B'])];
    $actor->sites()->attach(array_map(fn ($site) => $site->id, $sites));
    $period = app(CreateBusinessPeriod::class)->handle($actor, 'upgrade-core-period-create', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
    app(ActivateBusinessPeriod::class)->handle($actor, 'upgrade-core-period-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
    $records = [];
    foreach ($sites as $index => $site) {
        $key = 'upgrade-core-'.$index;
        $opening = app(SaveOpeningBalance::class)->handle($actor, $key.'-stock-save', ['site_id' => $site->id, 'code' => 'CORE-STOCK-'.$index,
            'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '30',
            'lines' => [['lot_code' => 'CORE-LOT-'.$index, 'product_id' => $product->id, 'condition' => 'SELLABLE', 'qty' => '30', 'origin_received_at' => '2026-11-25T01:00:00Z']]]);
        app(PostOpeningBalance::class)->handle($actor, $key.'-stock-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $shift = app(OpenShift::class)->handle($actor, $key.'-shift-open', ['site_id' => $site->id, 'business_period_id' => $period['document_id']]);
        $saleInput = ['site_id' => $site->id, 'expected_shift_id' => $shift['document_id'], 'sale_kind' => 'WHOLESALE', 'customer_id' => $customer->id,
            'groups' => [['product_id' => $product->id, 'total_qty' => '2', 'unit_price' => '10000']]];
        $sale = app(PostSale::class)->handle($actor, $key.'-sale', [...$saleInput, 'preview_token' => app(PreviewSale::class)->handle($actor, $saleInput)['preview_token']]);
        $countResult = app(BeginStockCount::class)->handle($actor, $key.'-count-begin', ['site_id' => $site->id, 'expected_shift_id' => $shift['document_id'], 'version' => 1]);
        $count = StockCount::query()->findOrFail($countResult['document_id']);
        $lines = $count->lines()->orderBy('line_no')->get()->map(fn ($line) => ['id' => $line->id, 'actual_qty' => $line->book_qty,
            'new_waste_qty' => '0', 'waste_reason_id' => null, 'adjustment_reason_id' => null])->all();
        app(SaveStockCount::class)->handle($actor, $count->id, $key.'-count-save', ['version' => $count->version, 'lines' => $lines]);
        app(SubmitStockCount::class)->handle($actor, $count->id, $key.'-count-submit', ['version' => $count->fresh()->version]);
        app(ApproveStockCount::class)->handle($actor, $count->id, $key.'-count-approve', ['version' => $count->fresh()->version]);
        $closed = app(CloseShift::class)->handle($actor, $shift['document_id'], $key.'-close', ['stock_count_id' => $count->id,
            'stock_count_version' => $count->fresh()->version, 'version' => Shift::query()->findOrFail($shift['document_id'])->version]);
        $snapshot = ShiftCloseSnapshot::query()->findOrFail($closed['document_id']);
        $records[] = ['site_id' => $site->id, 'legacy_shift_id' => $shift['document_id'], 'legacy_sale_id' => $sale['document_id'],
            'snapshot_id' => $snapshot->id, 'fingerprint' => $snapshot->snapshot_fingerprint];
    }
    $tables = [];
    foreach (TestSchemaLifecycle::tableListing(DB::connection()) as $table) {
        if ($table === 'migrations') {
            continue;
        }
        $columns = Schema::getColumnListing($table);
        $rows = DB::table($table)->get($columns)->map(fn ($row) => app(CanonicalPayload::class)->hash((array) $row))->all();
        sort($rows, SORT_STRING);
        $tables[$table] = ['columns' => $columns, 'count' => count($rows), 'hash' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
    }
    $result = ['legacy_warehouse_schema' => true, 'migration_count' => DB::table('migrations')->count(),
        'financial_tables_absent' => ! Schema::hasTable('customer_site_accounts'), 'transaction_level' => DB::transactionLevel(),
        'foreign_key_checks' => (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value,
        'actor_id' => $actor->id, 'customer_id' => $customer->id, 'unknown_customer_id' => $unknown->id, 'product_id' => $product->id,
        'period_id' => $period['document_id'], 'sites' => $records, 'tables' => $tables,
        'migrations' => DB::table('migrations')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()];
    file_put_contents($configuration['output'], json_encode($result, JSON_THROW_ON_ERROR));
    chmod($configuration['output'], 0600);
} catch (Throwable $error) {
    fwrite(STDERR, 'Core upgrade fixture failed: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
}

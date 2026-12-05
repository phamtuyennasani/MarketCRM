<?php

namespace Tests\Feature\Payments\Upgrade;

use App\Models\CashCount;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Product;
use App\Models\ReceivableCutoverBatch;
use App\Models\Sale;
use App\Models\Site;
use App\Models\User;
use App\Modules\Payments\Actions\CollectDebt;
use App\Modules\Payments\Actions\PreviewDebtCollection;
use App\Modules\Payments\CashClose\Actions\ApproveCashCount;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\SaveCashCount;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Actions\SubmitCashCount;
use App\Modules\Payments\Cutover\Actions\ActivateCutover;
use App\Modules\Payments\Cutover\Actions\FreezeLegacy;
use App\Modules\Payments\Cutover\Actions\PrepareCutover;
use App\Modules\Payments\PaymentInformationService;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Commands\CanonicalPayload;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Feature\Payments\Cutover\CutoverCommandTestCase;
use Tests\Support\TestSchemaLifecycle;

final class TwoSiteCutoverUpgradeTest extends CutoverCommandTestCase
{
    public function test_actual_core_two_site_history_upgrades_then_public_cutover_and_financial_commands_replay_without_synthetic_debt(): void
    {
        $core = $this->coreFixture();
        $this->assertTrue($core['legacy_warehouse_schema']);
        // The worker installs current core only: three additive 04/12 core
        // migrations are included, while all seven payments migrations are absent.
        $this->assertSame(26, $core['migration_count']);
        $this->assertTrue($core['financial_tables_absent']);
        $this->assertSame(1, $core['foreign_key_checks']);
        $this->assertSame(0, $core['transaction_level']);
        $this->assertFalse(Schema::hasTable('customer_site_accounts'));
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertSame(33, DB::table('migrations')->count());
        $this->assertSame($core['migrations'], DB::table('migrations')->where('id', '<=', $core['migration_count'])->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        foreach ($core['tables'] as $table => $facts) {
            $this->assertSame($facts['hash'], $this->tableHash($table, $facts['columns']), $table.' changed while upgrading.');
        }
        foreach (['customer_site_accounts', 'opening_receivables', 'receivable_entries', 'cash_sessions', 'cash_sources', 'cash_events', 'payment_receipts'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), 'Upgrade must not invent '.$table);
        }
        $this->actor = User::query()->findOrFail($core['actor_id']);
        $this->customer = Customer::query()->findOrFail($core['customer_id']);
        $this->product = Product::query()->findOrFail($core['product_id']);
        $prepared = [];
        $frozen = [];
        $opening = [];
        foreach ($core['sites'] as $index => $record) {
            $this->site = Site::query()->findOrFail($record['site_id']);
            $this->shift = $record['legacy_shift_id'];
            $prepared[$index] = $this->prepareCutover('upgrade-prepare-'.$index);
            $freezeInput = $this->freezeInput();
            $frozen[$index] = ['input' => $freezeInput, 'result' => $this->freezeCutover('upgrade-freeze-'.$index)];
            $opening[$index] = $this->opening($index === 0 ? '125000' : '0', 'upgrade-debt-opening-'.$index);
            $this->assertSame('UNKNOWN_PRE_CUTOVER', app(PaymentInformationService::class)->saleStatus(Sale::query()->findOrFail($record['legacy_sale_id']), $this->actor));
        }
        $period = $this->nextCutoverPeriod();
        $activations = [];
        $cashOpens = [];
        foreach ($core['sites'] as $index => $record) {
            $this->site = Site::query()->findOrFail($record['site_id']);
            $this->batch = ReceivableCutoverBatch::query()->findOrFail($prepared[$index]['document_id']);
            $activationInput = $this->activateInput($period);
            $activations[$index] = ['input' => $activationInput, 'result' => $this->activateCutover($period, 'upgrade-activate-'.$index)];
        }
        config(['payments.enabled' => true]);
        foreach ($core['sites'] as $index => $record) {
            $input = ['site_id' => $record['site_id'], 'business_period_id' => $period, 'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]];
            $result = app(OpenShift::class)->handle($this->actor, 'upgrade-cash-open-'.$index, $input);
            $cashOpens[$index] = ['input' => $input, 'result' => $result];
            $this->assertSame('STOCK_AND_CASH', $result['operating_mode']);
            $unknown = app(PaymentInformationService::class)->account($this->actor, $core['unknown_customer_id'], $record['site_id']);
            $this->assertSame('NOT_INITIALIZED', $unknown['initialization_status']);
            $this->assertNull($unknown['balance']);
        }
        $this->site = Site::query()->findOrFail($core['sites'][0]['site_id']);
        $this->shift = $cashOpens[0]['result']['document_id'];
        $saleInput = [...$this->input('10', '40000'), 'sale_kind' => 'WHOLESALE', 'customer_id' => $this->customer->id, 'amount_tendered' => '250000'];
        $saleInput['preview_token'] = app(PreviewSale::class)->handle($this->actor, $saleInput)['preview_token'];
        $sale = app(PostSale::class)->handle($this->actor, 'upgrade-full-checkout', $saleInput);
        $collection = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'customer_id' => $this->customer->id, 'amount_tendered' => '50000'];
        $collection['preview_token'] = app(PreviewDebtCollection::class)->handle($this->actor, $collection)['preview_token'];
        $collected = app(CollectDebt::class)->handle($this->actor, 'upgrade-full-collect', $collection);
        $this->assertSame('225000', CustomerSiteAccount::query()->where('site_id', $this->site->id)->where('customer_id', $this->customer->id)->sole()->balance);
        $cash = CashSession::query()->findOrFail($cashOpens[0]['result']['cash_session']['document_id']);
        $this->assertSame('300000', $cash->posted_balance);
        $stock = $this->beginCount('upgrade-cash-count-begin');
        $cashCount = CashCount::query()->where('stock_count_id', $stock->id)->sole();
        app(SaveCashCount::class)->handle($this->actor, 'upgrade-cash-count-save', ['cash_count_id' => $cashCount->id, 'expected_version' => $cashCount->version,
            'counted_amount' => '300000', 'reason' => 'Kiểm đếm sau nâng cấp và thu tiền thật.']);
        app(SubmitCashCount::class)->handle($this->actor, 'upgrade-cash-count-submit', ['cash_count_id' => $cashCount->id, 'expected_version' => $cashCount->fresh()->version]);
        app(ApproveCashCount::class)->handle($this->actor, 'upgrade-cash-count-approve', ['cash_count_id' => $cashCount->id, 'expected_version' => $cashCount->fresh()->version]);
        $stock = $this->approveCount($this->saveCount($stock, key: 'upgrade-cash-stock-save'));
        app(CloseShift::class)->handle($this->actor, $this->shift, 'upgrade-cash-close', [...$this->closeInput($stock),
            'cash_count_id' => $cashCount->id, 'cash_count_version' => $cashCount->fresh()->version]);
        $handover = app(CreateCashHandover::class)->handle($this->actor, 'upgrade-handover-create', ['cash_count_id' => $cashCount->id, 'expected_version' => $cashCount->fresh()->version]);
        app(SendCashHandover::class)->handle($this->actor, 'upgrade-handover-send', ['handover_id' => $handover['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'RETAINED', 'recipient_id' => $this->actor->id, 'amount' => '300000']]]);
        $this->assertSame('300000', CashHandoverLine::query()->where('handover_id', $handover['document_id'])->sole()->outstanding_amount);
        $before = $this->counts();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        foreach ($core['sites'] as $index => $record) {
            $this->assertCommandResultSame($prepared[$index], app(PrepareCutover::class)->handle($this->actor, 'upgrade-prepare-'.$index, ['site_id' => $record['site_id'], 'code' => 'CUTOVER-PUBLIC',
                'proposed_cutoff_at' => '2026-12-02T09:00:00.000001Z', 'source_note' => 'Đã kiểm tra sổ đối chiếu thực tế.']));
            $this->assertCommandResultSame($frozen[$index]['result'], app(FreezeLegacy::class)->handle($this->actor, 'upgrade-freeze-'.$index, $frozen[$index]['input']));
            $this->assertCommandResultSame($activations[$index]['result'], app(ActivateCutover::class)->handle($this->actor, 'upgrade-activate-'.$index, $activations[$index]['input']));
            $this->assertCommandResultSame($cashOpens[$index]['result'], app(OpenShift::class)->handle($this->actor, 'upgrade-cash-open-'.$index, $cashOpens[$index]['input']));
        }
        $this->assertCommandResultSame($sale, app(PostSale::class)->handle($this->actor, 'upgrade-full-checkout', $saleInput));
        $this->assertCommandResultSame($collected, app(CollectDebt::class)->handle($this->actor, 'upgrade-full-collect', $collection));
        $this->assertSame($before, $this->counts());
        $this->assertSame('CLOSED', $cash->fresh()->state);
        $this->assertSame('OPEN', CashSession::query()->findOrFail($cashOpens[1]['result']['cash_session']['document_id'])->state);
        foreach (['crm:reconcile-inventory', 'crm:reconcile-receivables', 'crm:reconcile-settlement-corrections', 'crm:reconcile-refunds', 'crm:reconcile-cash'] as $command) {
            $this->artisan($command)->assertSuccessful();
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@SESSION.foreign_key_checks AS value')->value);
    }

    private function coreFixture(): array
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSchemaLifecycle::invalidate();
        $directory = storage_path('framework/testing/b19-upgrade-'.bin2hex(random_bytes(12)));
        mkdir($directory, 0700, true);
        $configuration = $directory.'/configuration.json';
        $output = $directory.'/result.json';
        file_put_contents($configuration, json_encode(['connection' => DB::connection()->getConfig(), 'report_connection' => config('database.connections.mysql_report'),
            'test_databases' => config('crm.test_databases'), 'test_hosts' => config('crm.test_hosts'), 'output' => $output], JSON_THROW_ON_ERROR));
        chmod($configuration, 0600);
        try {
            $worker = new Process([PHP_BINARY, base_path('tests/Support/Upgrade/two-site-core-fixture.php'), $configuration], base_path(),
                // Native-FK DDL on the Windows development server is slower
                // than the Linux CI fixture; keep the same data assertions.
                ['APP_ENV' => 'testing'], timeout: PHP_OS_FAMILY === 'Windows' ? 900 : 120);
            $worker->run();
            $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
            DB::purge('mysql');
            DB::purge('mysql_report');

            return json_decode(file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            foreach (glob($directory.'/*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($directory);
        }
    }

    private function tableHash(string $table, array $columns): string
    {
        $rows = DB::table($table)->get($columns)->map(fn ($row) => app(CanonicalPayload::class)->hash((array) $row))->all();
        sort($rows, SORT_STRING);

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function counts(): array
    {
        $result = [];
        foreach (['migrations', 'opening_receivables', 'receivable_entries', 'cash_sources', 'cash_source_uses', 'cash_events', 'cash_sessions', 'payment_receipts',
            'sale_settlement_snapshots', 'request_results', 'audit_logs', 'shifts', 'cash_counts', 'cash_handovers', 'cash_handover_lines'] as $table) {
            $result[$table] = DB::table($table)->count();
        }

        return $result;
    }
}

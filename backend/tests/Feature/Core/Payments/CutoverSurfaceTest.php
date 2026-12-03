<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Payments;

use App\Livewire\Shifts\Index;
use App\Modules\Payments\NullShiftCashOpening;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\Feature\Core\StockCounts\StockCountTestCase;
use Tests\Support\AuthenticatesApiDevice;

final class CutoverSurfaceTest extends StockCountTestCase
{
    use AuthenticatesApiDevice;

    public function test_real_core_boot_omits_cutover_routes_and_direct_reads_stop_before_sql(): void
    {
        $process = new Process([PHP_BINARY, 'tests/Support/Payments/CoreCutoverSurfaceFixture.php'], dirname(__DIR__, 4),
            ['CRM_SCHEMA_PROFILE' => 'core', 'CRM_PAYMENTS_ENABLED' => 'false'], timeout: 30);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('core', $result['profile']);
        $this->assertSame([], $result['routes']);
        $this->assertSame([], $result['queries']);
        $this->assertSame(['PAYMENTS_MODULE_UNAVAILABLE', 'PAYMENTS_MODULE_UNAVAILABLE'], $result['codes']);
        $this->assertSame(NullShiftCashOpening::class, $result['bridge']);
    }

    public function test_stock_only_public_opening_context_and_crm_review_keep_core_isolated_from_financial_tables(): void
    {
        $this->stock();
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'surface-next-period', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'surface-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->authenticateApiDevice($this->actor);
        $moneyQueries = [];
        DB::listen(static function (QueryExecuted $event) use (&$moneyQueries): void {
            if (preg_match('/\b(cash_\w+|customer_site_accounts|customer_financial_provenance|receivable\w*|opening_receivables|site_payment_settings|refund_\w+|return_financial_resolutions|settlement_\w+|payment_receipts|sale_settlement_snapshots)\b/i', $event->sql)) {
                $moneyQueries[] = $event->sql;
            }
        });
        try {
            $this->getJson('/api/v1/shifts/opening-context?site_id='.$this->site->id)->assertOk()->assertJsonPath('data.mode', 'STOCK_ONLY')
                ->assertJsonPath('data.source_options', [])->assertJsonPath('data.cash_opening_required', false);
            $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
            $form = Livewire::test(Index::class)->call('openForm')->assertSee('Chỉ kho')->assertDontSee('shift-cash-opening', false)
                ->call('review')->call('post')->assertSet('result.operating_mode', 'STOCK_ONLY')->assertSet('formOpen', false);
            $this->assertArrayNotHasKey('cash_session', $form->get('result'));
        } finally {
            Event::forget(QueryExecuted::class);
        }
        if (config('crm.schema_profile') === 'core') {
            $this->assertSame([], $moneyQueries);
            $this->get('/crm/receivable-cutovers')->assertNotFound();
            $this->getJson('/api/v1/receivable-cutovers?site_id='.$this->site->id)->assertNotFound();
        } else {
            $this->assertDatabaseCount('cash_sessions', 0);
            $this->assertDatabaseCount('cash_source_uses', 0);
        }
    }
}

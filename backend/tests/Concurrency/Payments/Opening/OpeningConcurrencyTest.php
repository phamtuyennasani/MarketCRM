<?php

namespace Tests\Concurrency\Payments\Opening;

use App\Models\CustomerFinancialProvenance;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Modules\Receivables\Actions\PostOpeningReceivable;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Payments\Opening\OpeningTestCase;

class OpeningConcurrencyTest extends OpeningTestCase
{
    public static function amounts(): array
    {
        return ['positive' => ['1000000'], 'zero is history' => ['0']];
    }

    #[DataProvider('amounts')]
    public function test_cn29_competing_distinct_keys_create_one_opening_for_a_missing_account(string $amount): void
    {
        $this->frozen();
        $input = $this->openingInput($amount);
        $results = app(OpeningProcessHarness::class)->run(['operation' => 'OPENING', 'actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'inputs' => ['a' => $input, 'b' => [...$input, 'code' => 'OPENING-COMPETITOR']], 'keys' => ['a' => 'race-opening-a', 'b' => 'race-opening-b']]);
        $this->assertSame('success', $results['a']['status']);
        $this->assertSame('RECEIVABLE_VERSION_CONFLICT', $results['b']['error_code']);
        $this->assertNotSame($results['a']['connection_id'], $results['b']['connection_id']);
        $this->assertNotSame($results['a']['process_id'], $results['b']['process_id']);
        $this->assertNotNull($results['a']['contention']);
        $this->assertSame(1, OpeningReceivable::count());
        $this->assertSame(1, ReceivableEntry::count());
        $this->assertSame(1, CustomerSiteAccount::count());
        $this->assertSame($amount, CustomerSiteAccount::query()->sole()->balance);
        $this->assertSame('1', CustomerSiteAccount::query()->sole()->last_sequence);
        $this->assertSame(1, RequestResult::query()->where('operation', PostOpeningReceivable::OPERATION)->count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_same_key_competitor_replays_one_opening_instead_of_adding_another_entry(): void
    {
        $this->frozen();
        $input = $this->openingInput('10');
        $results = app(OpeningProcessHarness::class)->run(['operation' => 'OPENING', 'actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'inputs' => ['a' => $input, 'b' => $input], 'keys' => ['a' => 'race-opening-same', 'b' => 'race-opening-same']]);
        $this->assertSame('success', $results['a']['status']);
        $this->assertSame('success', $results['b']['status']);
        $this->assertCommandResultSame($results['a']['result'], $results['b']['result']);
        $this->assertNotNull($results['a']['contention']);
        $this->assertSame(1, OpeningReceivable::count());
        $this->assertSame(1, ReceivableEntry::count());
    }

    public function test_competing_reductions_do_not_overdraw_or_append_an_unapproved_leg(): void
    {
        $this->active();
        $opening = $this->opening('100');
        $shift = $this->cashShift();
        $input = ['account_id' => $opening['account_id'], 'site_id' => $this->site->id, 'version' => $opening['version'],
            'expected_shift_id' => $shift->id, 'signed_amount' => '-60', 'code' => 'ADJUST-A', 'reason' => 'Đối chiếu', 'source_reference' => 'Biên bản A'];
        $results = app(OpeningProcessHarness::class)->run(['operation' => 'ADJUSTMENT', 'actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'inputs' => ['a' => $input, 'b' => [...$input, 'code' => 'ADJUST-B']], 'keys' => ['a' => 'race-adjust-a', 'b' => 'race-adjust-b']]);
        $this->assertSame('40', $results['a']['result']['balance']);
        $this->assertSame('RECEIVABLE_VERSION_CONFLICT', $results['b']['error_code']);
        $this->assertNotNull($results['a']['contention']);
        $this->assertSame('40', CustomerSiteAccount::query()->sole()->balance);
        $this->assertSame('2', CustomerSiteAccount::query()->sole()->last_sequence);
        $this->assertSame(2, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }

    public function test_native_customer_same_command_has_one_epoch_proof_and_one_zero_account(): void
    {
        $this->active();
        $input = ['code' => 'NATIVE-RACE', 'name' => 'Khách đồng thời', 'type' => 'WHOLESALE'];
        $results = app(OpeningProcessHarness::class)->run(['operation' => 'NATIVE', 'actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'inputs' => ['a' => $input, 'b' => $input], 'keys' => ['a' => 'race-native-same', 'b' => 'race-native-same']]);
        $this->assertSame('success', $results['a']['status']);
        $this->assertCommandResultSame($results['a']['result'], $results['b']['result']);
        $this->assertNotNull($results['a']['contention']);
        $this->assertSame(1, CustomerFinancialProvenance::count());
        $this->assertSame(1, CustomerSiteAccount::count());
        $this->assertSame('READY', CustomerSiteAccount::query()->sole()->initialization_status);
        $this->assertSame('0', CustomerSiteAccount::query()->sole()->last_sequence);
        $this->assertSame(0, ReceivableEntry::count());
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }
}

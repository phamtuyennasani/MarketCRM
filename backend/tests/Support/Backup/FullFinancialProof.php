<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use App\Models\CashCount;
use App\Models\CashHandover;
use App\Models\CustomerSiteAccount;
use App\Models\ReportExport;
use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Modules\Payments\Corrections\Services\CorrectionResultLookup;
use App\Modules\Payments\Corrections\Services\EffectiveReceiptState;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Cutover\Services\CutoverState;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Support\Backup\FullFixtureManifest;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\RequestResultLookup;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Extra full-profile proof. Every table remains covered by ApplicationVerifier's MutationGuard. */
final class FullFinancialProof
{
    /** @var array<string,mixed> */
    private array $financial;

    /** @param array<string,mixed> $fixture */
    public function __construct(private array $fixture)
    {
        FullFixtureManifest::validate($fixture);
        $this->financial = $fixture['financial'];
    }

    public function inventoryTotal(): string
    {
        $total = BigDecimal::zero();
        foreach ($this->fixture['warehouse']['expected_inventory'] as $row) {
            $total = $total->plus($row['qty']);
        }

        return (string) $total->toScale(3);
    }

    /** @return array<string,int> */
    public function read(): array
    {
        foreach (['inventory', 'receivables', 'settlement-corrections', 'refunds', 'cash'] as $ledger) {
            $this->expect(Artisan::call('crm:reconcile-'.$ledger) === 0);
        }
        foreach ($this->financial['correction_ids'] as $id) {
            $source = SettlementCorrection::on('mysql_report')->whereKey($id)->firstOrFail();
            $claim = RequestResult::on('mysql_report')->whereKey($source->create_request_result_id)->firstOrFail();
            app(CorrectionResultLookup::class)->read(User::on('mysql_report')->whereKey($claim->actor_user_id)->firstOrFail(), CorrectionSourceProof::CREATE, $source->site_id, $claim->id, $claim->result_payload);
        }

        app(ReadSnapshot::class)->run(function (): void {
            foreach ($this->financial['receipt_ids'] as $id) {
                app(EffectiveReceiptState::class)->read($id);
            }
            foreach ($this->financial['resolution_ids'] as $id) {
                app(ReturnFinancialState::class)->read($id);
            }
            foreach ($this->financial['cash_count_ids'] as $id) {
                app(CashCountState::class)->read(CashCount::query()->whereKey($id)->firstOrFail());
            }
            foreach ($this->financial['handover_ids'] as $id) {
                app(CashHandoverState::class)->read(CashHandover::query()->whereKey($id)->firstOrFail());
            }
            foreach ($this->financial['movement_ids'] as $id) {
                app(CashFundMovementState::class)->read($id);
            }
            foreach (DB::table('receivable_cutover_batches')->pluck('id') as $id) {
                app(CutoverState::class)->read($id);
            }
            foreach ($this->financial['unknown_customer_ids'] as $id) {
                $this->expect(DB::connection('mysql_report')->table('customers')->where('id', $id)->exists()
                    && ! DB::connection('mysql_report')->table('customer_site_accounts')->where('customer_id', $id)->where('initialization_status', 'READY')->exists()
                    && ! DB::connection('mysql_report')->table('receivable_entries')->where('customer_id', $id)->exists());
            }
            foreach ($this->financial['expected_accounts'] as $expected) {
                $row = CustomerSiteAccount::on('mysql_report')->whereKey($expected['id'])->first();
                $this->expect($row !== null && $row->balance === $expected['balance'] && (int) $row->version === $expected['version']
                    && $row->last_sequence === $expected['sequence']);
            }
            foreach ($this->financial['expected_obligations'] as $expected) {
                $proof = app(RefundObligationState::class)->read($expected['id']);
                foreach (['approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount', 'version'] as $field) {
                    $this->expect($proof->current[$field] === $expected[$field]);
                }
            }
            foreach ($this->financial['expected_cash'] as $expected) {
                $proof = app(CashReservationState::class)->read($expected['id'])->body;
                $this->expect($proof['cash']['state'] === $expected['state'] && $proof['cash']['posted_balance'] === $expected['balance']
                    && $proof['cash']['version'] === $expected['version'] && $proof['cash']['last_sequence'] === $expected['sequence']
                    && $proof['reserved_amount'] === $expected['reserved_amount'] && $proof['available_amount'] === $expected['available_amount']);
            }
        });

        return ['financial_reconciliations' => 5, 'financial_source_groups' => 8,
            'verified_cash_sessions' => count($this->financial['expected_cash']), 'verified_refund_obligations' => count($this->financial['expected_obligations'])];
    }

    /** @return array<string,int> */
    public function replay(bool $execute): array
    {
        $canonical = app(CanonicalPayload::class);
        foreach ($this->financial['replays'] as $expected) {
            $actor = User::query()->whereKey($expected['actor_id'])->firstOrFail();
            $claim = RequestResult::query()->where('actor_user_id', $actor->id)->where('operation', $expected['operation'])
                ->where('request_key', $expected['request_key'])->where('site_id', $expected['site_id'])->sole();
            $this->expect($claim->posted_at !== null && $canonical->hash($claim->result_payload) === $expected['result_sha256']);
            $lookup = app(RequestResultLookup::class)->handle($actor, array_intersect_key($expected, array_flip(['operation', 'request_key', 'site_id'])));
            $wrapped = [...$claim->result_payload, 'operation' => $expected['operation'], 'request_key' => $expected['request_key'], 'site_id' => $expected['site_id']];
            $this->expect($canonical->hash($lookup) === $canonical->hash($wrapped));
            if ($execute) {
                $response = $this->http($actor->id, $expected['api_path'], 'POST', json_decode(Crypt::decryptString($expected['input_encrypted']), true, flags: JSON_THROW_ON_ERROR), $expected['request_key']);
                $decoded = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
                $this->expect($response['status'] === 200 && $canonical->hash($decoded) === $canonical->hash($wrapped));
            }
        }

        return ['financial_original_results' => count($this->financial['replays']), 'financial_same_key_replays' => $execute ? count($this->financial['replays']) : 0];
    }

    /** @return array<string,int> */
    public function csv(bool $regenerate): array
    {
        foreach ($this->financial['exports'] as $expected) {
            $record = ReportExport::query()->whereKey($expected['id'])->firstOrFail();
            $this->expect($record->kind === $expected['kind'] && $record->sha256 === $expected['sha256']
                && $record->size === $expected['size'] && hash('sha256', $record->csv_content) === $expected['sha256']);
            $actor = User::query()->whereKey($expected['owner_actor_id'])->firstOrFail();
            app(FinancialReportExportService::class)->metadata($actor, $record->id);
            if ($regenerate) {
                Storage::disk('local')->delete($record->storage_path);
                $denied = $this->http($expected['denied_actor_id'], '/api/v1/reports/payments/exports/'.$record->id);
                $this->expect(in_array($denied['status'], [403, 404], true) && ! Storage::disk('local')->exists($record->storage_path));
                $allowed = $this->http($actor->id, '/api/v1/reports/payments/exports/'.$record->id);
                $this->expect($allowed['status'] === 200 && hash('sha256', $allowed['body']) === $expected['sha256']);
            }
            $path = Storage::disk('local')->path($record->storage_path);
            $this->expect(is_file($path) && hash_file('sha256', $path) === $expected['sha256'] && filesize($path) === $expected['size']);
        }

        return ['financial_csv_snapshots' => count($this->financial['exports']), 'financial_csv_regenerated' => $regenerate ? count($this->financial['exports']) : 0];
    }

    /** @param array<string,mixed> $input
     * @return array{status:int,body:string} */
    private function http(string $actorId, string $path, string $method = 'GET', array $input = [], ?string $key = null): array
    {
        $actors = array_column($this->fixture['warehouse']['actors'], null, 'id');
        $token = Crypt::decryptString($actors[$actorId]['token_encrypted']);
        app('auth')->forgetGuards();
        $request = Request::create($path, $method, $input, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_IDEMPOTENCY_KEY' => $key ?? '', 'REMOTE_ADDR' => '127.0.0.1']);
        $kernel = app(Kernel::class);
        $response = $kernel->handle($request);
        $body = ResponseBody::read($response);
        $kernel->terminate($request, $response);
        app('auth')->forgetGuards();

        return ['status' => $response->getStatusCode(), 'body' => $body];
    }

    private function expect(bool $condition): void
    {
        if (! $condition) {
            throw new RuntimeException('Full financial restore proof differs from its literal fixture.');
        }
    }
}

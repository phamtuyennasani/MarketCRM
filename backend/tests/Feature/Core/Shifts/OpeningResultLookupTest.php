<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Shifts;

use App\Models\Permission;
use App\Models\RequestResult;
use App\Modules\Shifts\ShiftCommands;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpeningResultLookupTest extends ShiftsTestCase
{
    public function test_stock_only_open_result_can_be_recovered_after_write_permission_is_lost_without_money_queries(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $input = ['business_period_id' => $period->id, 'site_id' => $site->id];
        $opened = app(ShiftCommands::class)->open($actor, 'b19-core-open', $input);
        $role = $actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->where('code', 'shifts.open')->sole());
        $before = DB::table('request_results')->count();
        $moneySql = [];
        DB::listen(function (QueryExecuted $query) use (&$moneySql): void {
            if (preg_match('/`(?:cash_|receivable|customer_site_accounts|site_payment_settings|payment_receipts|refund_)/', $query->sql) === 1) {
                $moneySql[] = $query->sql;
            }
        });
        $replay = app(ShiftCommands::class)->open($actor, 'b19-core-open', $input);
        $this->assertSame(app(CanonicalPayload::class)->hash($opened), app(CanonicalPayload::class)->hash($replay));
        $lookup = app(RequestResultLookup::class)->handle($actor, ['operation' => 'shifts.open', 'request_key' => 'b19-core-open', 'site_id' => $site->id]);
        $this->assertSame($opened['document_id'], $lookup['document_id']);
        $this->assertSame('STOCK_ONLY', $lookup['operating_mode']);
        $this->assertArrayNotHasKey('cash_session', $lookup);
        $this->assertSame([], $moneySql);
        $this->assertSame($before, DB::table('request_results')->count());
        $role->permissions()->detach(Permission::query()->where('code', 'shifts.view')->sole());
        $this->expectException(AuthorizationException::class);
        app(RequestResultLookup::class)->handle($actor, ['operation' => 'shifts.open', 'request_key' => 'b19-core-open', 'site_id' => $site->id]);
    }

    public function test_missing_and_pending_open_results_remain_indeterminate_and_private_to_the_owner(): void
    {
        $site = $this->readySite();
        $owner = $this->actor(sites: [$site]);
        $other = $this->actor(sites: [$site]);
        $filters = ['operation' => 'shifts.open', 'request_key' => 'b19-pending-open', 'site_id' => $site->id];
        $this->missing(fn () => app(RequestResultLookup::class)->handle($owner, $filters));
        RequestResult::query()->create(['operation' => 'shifts.open', 'request_key' => $filters['request_key'],
            'actor_user_id' => $owner->id, 'site_id' => $site->id, 'payload_hash' => hash('sha256', 'pending-fixture')]);
        $before = DB::table('request_results')->count();
        try {
            app(RequestResultLookup::class)->handle($owner, $filters);
            $this->fail('A pending claim cannot be treated as a failed or successful open.');
        } catch (RequestInProgress) {
            $this->assertSame($before, DB::table('request_results')->count());
        }
        $this->missing(fn () => app(RequestResultLookup::class)->handle($other, $filters));
        $owner->sites()->detach();
        try {
            app(RequestResultLookup::class)->handle($owner, $filters);
            $this->fail('Pending lookup requires current assignment.');
        } catch (AuthorizationException) {
            $this->assertSame($before, DB::table('request_results')->count());
        }
    }

    public function test_stock_open_rejects_financial_input_and_tampered_result_without_exposing_a_cash_sidecar(): void
    {
        $site = $this->readySite();
        $actor = $this->actor(sites: [$site]);
        $period = $this->period($actor);
        $input = ['business_period_id' => $period->id, 'site_id' => $site->id];
        $before = DB::table('request_results')->count();
        try {
            app(ShiftCommands::class)->open($actor, 'b19-core-financial', [...$input, 'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]]);
            $this->fail('Stock-only opening must reject financial input.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('opening', $error->errors());
        }
        $this->assertSame($before, DB::table('request_results')->count());
        $result = app(ShiftCommands::class)->open($actor, 'b19-core-tamper', $input);
        DB::table('request_results')->where('request_key', 'b19-core-tamper')->update([
            'result_payload' => json_encode([...$result, 'cash_session' => ['posted_balance' => '999999']], JSON_THROW_ON_ERROR),
        ]);
        $this->missing(fn () => app(RequestResultLookup::class)->handle($actor, ['operation' => 'shifts.open', 'request_key' => 'b19-core-tamper', 'site_id' => $site->id]));
    }

    private function missing(\Closure $read): void
    {
        try {
            $read();
            $this->fail('An unproven result must not be returned.');
        } catch (DomainError $error) {
            $this->assertSame('REQUEST_RESULT_NOT_FOUND', $error->errorCode);
            $this->assertSame(404, $error->httpStatus);
        }
    }
}

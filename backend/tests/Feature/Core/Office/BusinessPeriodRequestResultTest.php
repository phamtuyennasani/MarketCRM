<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\AuditLog;
use App\Models\BusinessPeriod;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CancelBusinessPeriod;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Core\Shifts\ShiftsTestCase;

/** Global Office create/recovery contract, with committed native claims/audits in the guarded sandbox. */
final class BusinessPeriodRequestResultTest extends ShiftsTestCase
{
    private const string OPERATION = 'shifts.period.create';

    public function test_office_creates_one_global_draft_with_adjacent_dates_and_replays_without_field_permissions(): void
    {
        $actor = $this->actor(['periods.manage']);
        $site = Site::factory()->create();
        $this->actingAs($actor, 'web');
        $body = ['start_date' => '2026-12-10', 'end_date' => '2026-12-11'];
        $first = $this->postJson('/api/office/v1/business-periods', $body, ['Idempotency-Key' => 'office-global-create'])->assertOk()
            ->assertJsonPath('status', 'DRAFT')->assertJsonPath('version', 1)->assertJsonPath('site_id', null)->json();
        $period = BusinessPeriod::query()->findOrFail($first['document_id']);
        $this->assertSame('10/12/2026 → 11/12/2026', $period->label);
        $this->assertSame('Asia/Ho_Chi_Minh', $period->timezone);
        $this->assertSame(0, $actor->sites()->count());
        $this->assertEquals($first, $this->postJson('/api/office/v1/business-periods', [...$body, 'request_key' => 'office-global-create'])
            ->assertOk()->json());
        $this->postJson('/api/office/v1/business-periods', [...$body, 'code' => 'CHANGED'], ['Idempotency-Key' => 'office-global-create'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->assertSame(1, RequestResult::query()->where('operation', self::OPERATION)->count());
        $this->assertNull(RequestResult::query()->where('operation', self::OPERATION)->sole()->site_id);
        foreach ([['start_date' => '2026-12-12', 'end_date' => '2026-12-12'],
            ['start_date' => '2026-12-12', 'end_date' => '2026-12-14'],
            ['start_date' => '2026-12-12', 'end_date' => '2026-12-13', 'label' => 'Nhãn không đủ hai ngày'],
            ['start_date' => '2026-12-12', 'end_date' => '2026-12-13', 'status' => 'ACTIVE']] as $index => $invalid) {
            $this->postJson('/api/office/v1/business-periods', $invalid, ['Idempotency-Key' => 'invalid-period-'.$index])->assertUnprocessable();
        }
        $this->postJson('/api/office/v1/business-periods', $body, ['Idempotency-Key' => 'duplicate-period'])->assertConflict()->assertJsonPath('code', 'PERIOD_DATE_EXISTS');
        app(CancelBusinessPeriod::class)->handle($actor, 'cancel-original', ['business_period_id' => $period->id, 'version' => 1]);
        $replacement = $this->postJson('/api/office/v1/business-periods', [...$body, 'code' => 'REPLACEMENT-PERIOD'], ['Idempotency-Key' => 'replacement-period'])
            ->assertOk()->assertJsonPath('status', 'DRAFT')->json('document_id');
        $this->assertNotSame($period->id, $replacement);
        $this->assertSame(2, BusinessPeriod::query()->count());
        $this->assertSame(2, RequestResult::query()->where('operation', self::OPERATION)->count());
        $this->assertSame('CANCELLED', $period->fresh()->status);
        foreach (['/shifts/open', '/shifts/'.$site->id.'/close', '/shifts/'.$site->id.'/counts', '/stock-counts', '/stock-counts/'.$site->id.'/submit'] as $path) {
            $this->assertContains($this->postJson('/api/office/v1'.$path, [])->status(), [404, 405]);
        }
        foreach (['shifts', 'stock_counts', 'stock_events', 'stock_movements', 'stock_balances'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_completed_recovery_keeps_original_draft_after_activation_and_scoped_read_survives_manage_loss(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actor(['periods.manage', 'shifts.view'], [$site]);
        $this->actingAs($actor, 'web');
        $original = $this->create('original-global', '2026-12-02');
        app(ActivateBusinessPeriod::class)->handle($actor, 'later-activation', ['business_period_id' => $original['document_id'], 'version' => 1]);
        $before = $this->businessState();
        $response = $this->getJson($this->url('original-global'))->assertOk();
        $this->assertEquals($original, $response->json());
        $this->assertSame('DRAFT', $response->json('status'));
        $this->assertSame(1, $response->json('version'));
        $this->assertNull($response->json('site_id'));
        $this->assertSame($before, $this->businessState());
        foreach (['payload_hash', 'after_data', 'request_result_id', 'participants'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', $response->getContent());
        }
        $this->pending($actor, 'pending-without-document');
        $actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'periods.manage')->value('id'));
        $this->getJson($this->url('original-global'))->assertOk()->assertJsonPath('document_id', $original['document_id']);
        $this->getJson($this->url('pending-without-document'))->assertForbidden();
        $actor->sites()->detach($site);
        $this->getJson($this->url('original-global'))->assertForbidden();
    }

    public function test_recovery_requires_owned_global_claim_and_does_not_enable_the_mobile_operation(): void
    {
        $site = Site::factory()->create();
        $actor = $this->actor(['periods.manage']);
        $this->actingAs($actor, 'web');
        $this->create('owned-global', '2026-12-02');
        $claim = $this->claim('owned-global');
        $other = $this->actor(['periods.manage']);
        $this->actingAs($other, 'web')->getJson($this->url('owned-global'))->assertNotFound();
        $claim->update(['actor_user_id' => $other->id]);
        $this->getJson($this->url('owned-global'))->assertNotFound();
        $this->actingAs($actor, 'web')->getJson($this->url('owned-global'))->assertNotFound();
        $claim->update(['actor_user_id' => $actor->id, 'site_id' => $site->id]);
        $this->getJson($this->url('owned-global'))->assertNotFound();
        $claim->update(['site_id' => null, 'operation' => 'shifts.period.activate']);
        $this->getJson($this->url('owned-global'))->assertNotFound();
        $claim->update(['operation' => self::OPERATION]);
        foreach (['site_id='.$site->id, 'site_id=', 'actor_user_id='.$actor->id] as $extra) {
            $this->getJson($this->url('owned-global').'&'.$extra)->assertUnprocessable();
        }
        $this->getJson($this->url('not-known'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $this->authenticateApiDevice($actor);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => 'owned-global', 'site_id' => $site->id]))
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_malformed_results_and_audits_cannot_rebind_an_owned_key_to_another_period_or_escape_as_500(): void
    {
        $actor = $this->actor(['periods.manage']);
        $this->actingAs($actor, 'web');
        $original = $this->create('tamper-global', '2026-12-02');
        $second = $this->create('another-global', '2026-12-03');
        $claim = $this->claim('tamper-global');
        $native = $claim->result_payload;
        foreach (['not-an-object', 7, [], [...$native, 'version' => 1.5], [...$native, 'version' => '1'],
            [...$native, 'status' => 'ACTIVE'], [...$native, 'document_id' => (string) Str::uuid()],
            [...$native, 'private_field' => 'must-not-escape']] as $invalid) {
            $claim->update(['result_payload' => $invalid]);
            $response = $this->getJson($this->url('tamper-global'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
            $this->assertStringNotContainsString('must-not-escape', $response->getContent());
        }
        $claim->update(['result_reference' => $second['document_id'], 'result_payload' => [...$native, 'document_id' => $second['document_id']]]);
        $this->getJson($this->url('tamper-global'))->assertNotFound();
        $claim->update(['result_reference' => 'not-a-reference', 'result_payload' => $native]);
        $this->getJson($this->url('tamper-global'))->assertNotFound();
        $claim->update(['result_reference' => $original['document_id'], 'result_payload' => $native]);
        $audit = AuditLog::query()->where('operation', self::OPERATION)->where('request_key', 'tamper-global')->where('action', 'shifts.period.created')->sole();
        $creation = $audit->after_data;
        $this->assertSame('[REDACTED]', $creation['start_date']);
        $this->assertSame('[REDACTED]', $creation['end_date']);
        foreach (['bad-audit', [...$creation, 'version' => 1.5], [...$creation, 'code' => 'WRONG-CODE']] as $invalid) {
            $audit->update(['after_data' => $invalid]);
            $this->getJson($this->url('tamper-global'))->assertNotFound();
        }
        $audit->update(['after_data' => $creation]);
        $completed = AuditLog::query()->where('operation', self::OPERATION)->where('request_key', 'tamper-global')->where('action', 'command.completed')->sole();
        $completed->update(['after_data' => ['document_id' => $second['document_id']]]);
        $this->getJson($this->url('tamper-global'))->assertNotFound();
        $completed->update(['after_data' => ['document_id' => $original['document_id']]]);
        $this->getJson($this->url('tamper-global'))->assertOk()->assertJsonPath('document_id', $original['document_id']);
    }

    public function test_pending_and_completed_recovery_recheck_live_management_and_identity_after_source_reads(): void
    {
        $actor = $this->actor(['periods.manage']);
        $role = $actor->roles()->sole();
        $this->actingAs($actor, 'web');
        $this->create('live-global', '2026-12-02');
        $this->pending($actor, 'live-pending');
        $this->getJson($this->url('live-pending'))->assertStatus(202)->assertHeader('Retry-After', '1')->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revoked): void {
            if (! $revoked && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `request_results`')) {
                $revoked = true;
                $role->permissions()->detach();
            }
        });
        $this->getJson($this->url('live-pending'))->assertForbidden();
        $this->assertTrue($revoked);
        $role->permissions()->attach(Permission::query()->where('code', 'periods.manage')->value('id'));
        $revokedAfterAudits = false;
        DB::listen(function (QueryExecuted $event) use ($role, &$revokedAfterAudits): void {
            if (! $revokedAfterAudits && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $revokedAfterAudits = true;
                $role->permissions()->detach();
            }
        });
        $this->getJson($this->url('live-global'))->assertForbidden();
        $this->assertTrue($revokedAfterAudits);
        $other = $this->actor(['periods.manage']);
        $this->actingAs($other, 'web');
        $this->create('identity-global', '2026-12-04');
        $disabled = false;
        DB::listen(function (QueryExecuted $event) use ($other, &$disabled): void {
            if (! $disabled && $event->connectionName === 'mysql_report' && str_contains(strtolower($event->sql), 'from `audit_logs`')) {
                $disabled = true;
                DB::table('users')->where('id', $other->id)->update(['is_active' => false]);
            }
        });
        $this->getJson($this->url('identity-global'))->assertForbidden();
        $this->assertTrue($disabled);
    }

    /** @return array<string,mixed> */
    private function create(string $key, string $date): array
    {
        return $this->postJson('/api/office/v1/business-periods', ['start_date' => $date,
            'end_date' => (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')], ['Idempotency-Key' => $key])->assertOk()->json();
    }

    private function claim(string $key): RequestResult
    {
        return RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $key)->sole();
    }

    private function pending(User $actor, string $key): void
    {
        RequestResult::query()->create(['operation' => self::OPERATION, 'request_key' => $key, 'actor_user_id' => $actor->id,
            'site_id' => null, 'payload_hash' => str_repeat('a', 64)]);
    }

    private function url(string $key): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => self::OPERATION, 'request_key' => $key]);
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $result = [];
        foreach (['business_periods', 'business_period_sites', 'request_results', 'audit_logs', 'shifts', 'stock_events', 'stock_movements'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Office;

use App\Models\LotSalePriceSuggestion;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Inventory\Actions\PostLotSalePriceSuggestion;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Core\Reporting\ValuationTestCase;
use Tests\Support\AuthenticatesApiDevice;

/** Office-only recovery of an existing price command, using guarded committed native fixtures. */
final class LotPricingRecoveryTest extends ValuationTestCase
{
    use AuthenticatesApiDevice;

    public function test_office_recovers_the_original_suggestion_after_new_versions_without_business_writes(): void
    {
        $this->stock(['3']);
        $original = $this->suggest('0', 0, 'price-recovery-original');
        $this->suggest('15000', 1, 'price-recovery-later');
        $this->actingAs($this->actor, 'web');
        $before = $this->businessState();
        $response = $this->getJson($this->url('price-recovery-original'))->assertOk();
        $this->assertEquals([...$original, 'operation' => PostLotSalePriceSuggestion::OPERATION,
            'request_key' => 'price-recovery-original', 'site_id' => $this->site->id], $response->json());
        $this->assertSame('0.0000', $response->json('suggested_price'));
        $this->assertSame(1, $response->json('version'));
        $this->assertSame($before, $this->businessState());
        $this->assertSame(2, LotSalePriceSuggestion::query()->count());
        foreach (['payload_hash', 'result_payload', 'request_result_id'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'"', $response->getContent());
        }
    }

    public function test_recovery_is_owned_by_actor_and_site_and_does_not_register_the_mobile_operation(): void
    {
        $this->stock(['3']);
        $this->suggest('10000', 0, 'price-recovery-owned');
        $other = User::factory()->create();
        $other->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $other->sites()->attach($this->site);
        $this->actingAs($other, 'web')->getJson($this->url('price-recovery-owned'))->assertNotFound();
        $secondSite = Site::factory()->create();
        $this->actor->sites()->attach($secondSite);
        $this->actingAs($this->actor, 'web');
        $this->getJson($this->url('price-recovery-owned', $secondSite->id))->assertNotFound();
        $claim = RequestResult::query()->where('operation', PostLotSalePriceSuggestion::OPERATION)->where('request_key', 'price-recovery-owned')->sole();
        $claim->update(['site_id' => $secondSite->id]);
        $this->getJson($this->url('price-recovery-owned', $secondSite->id))->assertNotFound();
        $claim->update(['site_id' => $this->site->id]);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => PostLotSalePriceSuggestion::OPERATION,
            'request_key' => 'price-recovery-owned', 'site_id' => $this->site->id]))->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_completed_and_pending_recovery_recheck_all_five_current_read_alternatives(): void
    {
        $this->stock(['3']);
        $this->suggest('10000', 0, 'price-recovery-readable');
        RequestResult::query()->create(['operation' => PostLotSalePriceSuggestion::OPERATION, 'request_key' => 'price-recovery-pending',
            'actor_user_id' => $this->actor->id, 'site_id' => $this->site->id, 'payload_hash' => str_repeat('a', 64)]);
        $this->actingAs($this->actor, 'web');
        $this->getJson($this->url('price-recovery-pending'))->assertStatus(202)->assertHeader('Retry-After', '1')->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
        $permissions = ['costs.view', 'costs.manage', 'purchase-plans.view', 'purchase-plans.manage', 'stock.view'];
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        // sales.view remains present, but is deliberately not a recovery permission.
        $this->getJson($this->url('price-recovery-readable'))->assertForbidden();
        $this->getJson($this->url('price-recovery-pending'))->assertForbidden();
        foreach ($permissions as $permission) {
            $id = Permission::query()->where('code', $permission)->value('id');
            $role->permissions()->attach($id);
            $this->getJson($this->url('price-recovery-readable'))->assertOk()->assertJsonPath('suggested_price', '10000.0000');
            $this->getJson($this->url('price-recovery-pending'))->assertStatus(202)->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
            $role->permissions()->detach($id);
        }
        $role->permissions()->attach(Permission::query()->where('code', 'costs.view')->value('id'));
        $revoked = false;
        DB::listen(function (QueryExecuted $event) use ($role, $permissions, &$revoked): void {
            if (! $revoked && str_contains(strtolower($event->sql), 'from `lot_sale_price_suggestions`')) {
                $revoked = true;
                $role->permissions()->detach(Permission::query()->whereIn('code', $permissions)->pluck('id'));
            }
        });
        $response = $this->getJson($this->url('price-recovery-readable'))->assertForbidden();
        $this->assertTrue($revoked);
        $this->assertStringNotContainsString('10000.0000', $response->getContent());
    }

    public function test_missing_or_malformed_price_sources_remain_indeterminate_instead_of_returning_payloads(): void
    {
        $this->stock(['3']);
        $original = $this->suggest('10000', 0, 'price-recovery-malformed');
        $this->actingAs($this->actor, 'web');
        $this->getJson($this->url('price-recovery-unknown'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
        $claim = RequestResult::query()->where('operation', PostLotSalePriceSuggestion::OPERATION)->where('request_key', 'price-recovery-malformed')->sole();
        foreach ([['suggested_price' => '99999.0000'], ['lot_id' => (string) Str::uuid()], ['version' => 99],
            ['private_payload' => 'must not escape'], ['document_id' => (string) Str::uuid()]] as $change) {
            $claim->update(['result_payload' => [...$original, ...$change]]);
            $response = $this->getJson($this->url('price-recovery-malformed'))->assertNotFound()->assertJsonPath('code', 'REQUEST_RESULT_NOT_FOUND');
            $this->assertStringNotContainsString('must not escape', $response->getContent());
        }
        $missing = (string) Str::uuid();
        $claim->update(['result_reference' => $missing, 'result_payload' => [...$original, 'document_id' => $missing]]);
        $this->getJson($this->url('price-recovery-malformed'))->assertNotFound();
        $claim->update(['result_reference' => 'not-a-document', 'result_payload' => $original]);
        $this->getJson($this->url('price-recovery-malformed'))->assertNotFound();
    }

    /** @return array<string,mixed> */
    private function suggest(string $price, int $version, string $key): array
    {
        return app(PostLotSalePriceSuggestion::class)->handle($this->actor, $this->lots[0]->id, $key,
            ['site_id' => $this->site->id, 'suggested_price' => $price, 'expected_version' => $version, 'reason' => 'Xác nhận giá bán dự kiến']);
    }

    private function url(string $key, ?string $site = null): string
    {
        return '/api/office/v1/request-results?'.http_build_query(['operation' => PostLotSalePriceSuggestion::OPERATION,
            'request_key' => $key, 'site_id' => $site ?? $this->site->id]);
    }

    /** @return array<string,string> */
    private function businessState(): array
    {
        $result = [];
        foreach (['lots', 'lot_sale_price_suggestions', 'lot_cost_versions', 'request_results', 'stock_events', 'stock_movements', 'stock_balances', 'lot_valuation_requests'] as $table) {
            $rows = DB::table($table)->get()->map(fn ($row): string => json_encode((array) $row, JSON_THROW_ON_ERROR))->sort()->values()->all();
            $result[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $result;
    }
}

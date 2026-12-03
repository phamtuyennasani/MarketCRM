<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Cutover;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Permission;
use App\Models\ReceivableCutoverBatch;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\User;
use App\Modules\Shifts\Actions\OpenShift;

final class ApiTest extends CutoverApiTestCase
{
    public function test_freeze_candidate_uses_latest_business_period_when_close_timestamps_tie(): void
    {
        $this->stock();
        $this->prepareCutover();
        $old = $this->closeLegacy();
        $period = $this->nextCutoverPeriod();
        $this->shift = app(OpenShift::class)->handle($this->actor, 'api-next-legacy', ['site_id' => $this->site->id, 'business_period_id' => $period])['document_id'];
        $count = $this->approveCount($this->saveCount($this->beginCount('api-next-count'), key: 'api-next-save'));
        $this->closeCount($count, 'api-next-close');
        $new = ShiftCloseSnapshot::query()->where('shift_id', $this->shift)->sole();
        $this->assertTrue($old->closed_at->equalTo($new->closed_at));
        $this->authenticateApiDevice($this->actor);
        $before = $this->adapterDigest();
        $entry = $this->getJson('/api/v1/receivable-cutovers/'.$this->batch->id)->assertOk()
            ->assertJsonPath('data.legacy_basis', null)->assertJsonPath('data.freeze_candidate.snapshot_id', $new->id)->json('data');
        $this->assertAdapterUnchanged($before);
        $this->postJson('/api/v1/receivable-cutovers/'.$this->batch->id.'/freeze', [
            'site_id' => $this->site->id, 'expected_batch_version' => $entry['version'], 'expected_setting_version' => $entry['setting']['version'],
            'legacy_shift_id' => $entry['freeze_candidate']['shift_id'], 'legacy_close_snapshot_id' => $entry['freeze_candidate']['snapshot_id'],
            'expected_basis_fingerprint' => $entry['freeze_candidate']['fingerprint'],
        ], ['Idempotency-Key' => 'api-freeze-selected-latest'])->assertOk()->assertJsonPath('legacy_close_snapshot_id', $new->id);
    }

    public function test_public_http_prepare_freeze_opening_zero_and_positive_activate_then_cash_open_consumes_actual_source_once(): void
    {
        $this->stock(['10']);
        $this->authenticateApiDevice($this->actor);
        $prepare = ['site_id' => $this->site->id, 'code' => 'CUTOVER-HTTP', 'proposed_cutoff_at' => null, 'source_note' => 'Đã đối chiếu sổ ngoài CRM tới mốc khóa.'];
        $created = $this->postJson('/api/v1/receivable-cutovers', $prepare, ['Idempotency-Key' => 'http-prepare'])->assertOk()
            ->assertJsonPath('state', 'PREPARING')->assertJsonPath('version', 1)->json();
        $this->batch = ReceivableCutoverBatch::query()->whereKey($created['document_id'])->firstOrFail();
        $snapshot = $this->closeLegacy();
        $freeze = $this->freezeInput($snapshot);
        unset($freeze['cutover_batch_id']);
        $this->postJson('/api/v1/receivable-cutovers/'.$this->batch->id.'/freeze', $freeze, ['Idempotency-Key' => 'http-freeze'])->assertOk()
            ->assertJsonPath('state', 'LEGACY_FROZEN')->assertJsonPath('legacy_basis_fingerprint', $snapshot->snapshot_fingerprint);
        $this->batch->refresh();
        $this->postJson('/api/v1/opening-receivables', $this->openingInput('0'), ['Idempotency-Key' => 'http-opening-zero'])->assertOk();
        $positive = Customer::factory()->create();
        $input = [...$this->openingInput('125000', $positive), 'code' => 'OPENING-POSITIVE'];
        $this->postJson('/api/v1/opening-receivables', $input, ['Idempotency-Key' => 'http-opening-positive'])->assertOk();
        $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertSame('125000', CustomerSiteAccount::query()->where('customer_id', $positive->id)->sole()->balance);
        $unconfirmed = Customer::factory()->create();
        $period = $this->nextCutoverPeriod();
        $activate = $this->activateInput($period);
        unset($activate['cutover_batch_id']);
        $active = $this->postJson('/api/v1/receivable-cutovers/'.$this->batch->id.'/activate', $activate, ['Idempotency-Key' => 'http-activate'])->assertOk()
            ->assertJsonPath('state', 'ACTIVE')->json();
        $this->assertDatabaseMissing('customer_site_accounts', ['customer_id' => $unconfirmed->id]);
        config(['payments.enabled' => true]);
        $giver = User::factory()->create();
        $giver->sites()->attach($this->site);
        $source = $this->postJson('/api/v1/cash-sources', ['site_id' => $this->site->id, 'code' => 'B19-ACTUAL-FUNDING', 'confirmed_amount' => '500000',
            'giver_id' => $giver->id, 'receiver_id' => $this->actor->id, 'evidence_note' => 'Người nhận tự xác nhận đã nhận đủ tiền.'], ['Idempotency-Key' => 'http-source'])->assertOk()->json();
        $before = $this->adapterDigest();
        $context = $this->getJson('/api/v1/shifts/opening-context?site_id='.$this->site->id)->assertOk()
            ->assertJsonPath('data.mode', 'STOCK_AND_CASH')->assertJsonPath('data.source_options.0.id', $source['document_id']);
        $detail = $this->getJson('/api/v1/receivable-cutovers/'.$this->batch->id)->assertOk()->assertJsonPath('data.accounts.ready_count', 2);
        $this->assertNoPrivateCutoverFacts($context->json());
        $this->assertNoPrivateCutoverFacts($detail->json());
        $this->assertAdapterUnchanged($before);
        $open = ['site_id' => $this->site->id, 'business_period_id' => $period, 'opening' => ['opening_amount' => '500000', 'cash_source_ids' => [$source['document_id']]]];
        $opened = $this->postJson('/api/v1/shifts/open', $open, ['Idempotency-Key' => 'http-public-open'])->assertOk()
            ->assertJsonPath('operating_mode', 'STOCK_AND_CASH')->assertJsonPath('version', 1)
            ->assertJsonPath('cash_session.version', 1)->assertJsonPath('cash_session.posted_balance', '500000')->json();
        $before = $this->adapterDigest();
        config(['payments.enabled' => false]);
        $this->postJson('/api/v1/shifts/open', $open, ['Idempotency-Key' => 'http-public-open'])->assertOk()->assertJsonPath('document_id', $opened['document_id']);
        $this->getJson('/api/v1/request-results?'.http_build_query(['operation' => 'shifts.open', 'request_key' => 'http-public-open', 'site_id' => $this->site->id]))
            ->assertOk()->assertJsonPath('document_id', $opened['document_id'])->assertJsonPath('cash_session.posted_balance', '500000');
        $this->postJson('/api/v1/receivable-cutovers', $prepare, ['Idempotency-Key' => 'http-prepare'])->assertOk()->assertJsonPath('state', 'PREPARING');
        $this->assertAdapterUnchanged($before);
        $this->assertSame($active['activation_epoch_id'], $this->batch->fresh()->activation_epoch_id);
        $this->assertSame(1, CashSession::count());
        $this->assertSame(1, CashSourceUse::count());
        $this->assertSame(1, CashEvent::count());
    }

    public function test_route_owned_batch_strict_fields_and_stale_snapshot_or_versions_fail_without_writes(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->authenticateApiDevice($this->actor);
        $input = $this->freezeInput();
        unset($input['cutover_batch_id']);
        $before = $this->adapterDigest();
        foreach ([['cutover_batch_id' => $this->batch->id], ['activation_epoch_id' => $this->site->id], ['enabled' => true]] as $extra) {
            $this->postJson('/api/v1/receivable-cutovers/'.$this->batch->id.'/freeze', [...$input, ...$extra], ['Idempotency-Key' => 'strict-'.array_key_first($extra)])
                ->assertUnprocessable();
            $this->assertAdapterUnchanged($before);
        }
        foreach ([['expected_batch_version' => 99], ['expected_setting_version' => 99], ['expected_basis_fingerprint' => str_repeat('a', 64)]] as $change) {
            $this->postJson('/api/v1/receivable-cutovers/'.$this->batch->id.'/freeze', [...$input, ...$change], ['Idempotency-Key' => 'stale-'.array_key_first($change)])
                ->assertConflict();
            $this->assertAdapterUnchanged($before);
        }
        $this->getJson('/api/v1/receivable-cutovers?site_id='.$this->site->id.'&enabled=1')->assertUnprocessable();
        $this->getJson('/api/v1/shifts/opening-context?site_id='.$this->site->id.'&mode=STOCK_AND_CASH')->assertUnprocessable();
        $this->assertAdapterUnchanged($before);
    }

    public function test_cutover_read_permissions_site_isolation_and_profile_revocation_never_expose_private_account_facts(): void
    {
        $this->stock();
        $this->prepareCutover();
        $this->closeLegacy();
        $this->freezeCutover();
        $this->opening('125000');
        $manager = $this->adapterActor(['payments.cutover.manage']);
        $foreign = Site::factory()->create();
        $this->authenticateApiDevice($manager);
        $before = $this->adapterDigest();
        $data = $this->getJson('/api/v1/receivable-cutovers/'.$this->batch->id)->assertOk()->assertJsonMissingPath('data.accounts')->json();
        $this->assertNoPrivateCutoverFacts($data);
        $this->assertStringNotContainsString($this->customer->id, json_encode($data, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('125000', json_encode($data, JSON_THROW_ON_ERROR));
        $this->getJson('/api/v1/receivable-cutovers?site_id='.$foreign->id)->assertForbidden();
        $this->assertAdapterUnchanged($before);
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/receivable-cutovers/'.$this->batch->id)->assertOk()->assertJsonPath('data.accounts.ready_count', 1);
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'customers.view')->sole()->id);
        $this->getJson('/api/v1/receivable-cutovers/'.$this->batch->id)->assertOk()->assertJsonMissingPath('data.accounts');
        $manager->sites()->detach($this->site);
        $this->authenticateApiDevice($manager);
        $this->getJson('/api/v1/receivable-cutovers/'.$this->batch->id)->assertForbidden();
    }

    public function test_public_zero_opening_has_new_zero_evidence_and_cash_sidecar_requires_current_cash_view(): void
    {
        $period = $this->actualActivatedPeriod();
        $this->authenticateApiDevice($this->actor);
        $before = $this->adapterDigest();
        foreach ([[], ['opening' => ['opening_amount' => 0, 'cash_source_ids' => []]], ['operating_mode' => 'STOCK_ONLY']] as $extra) {
            $this->postJson('/api/v1/shifts/open', ['site_id' => $this->site->id, 'business_period_id' => $period, ...$extra], ['Idempotency-Key' => 'missing-opening-'.count($extra).'-'.array_key_first($extra)])
                ->assertUnprocessable();
            $this->assertAdapterUnchanged($before);
        }
        $opened = $this->postJson('/api/v1/shifts/open', ['site_id' => $this->site->id, 'business_period_id' => $period, 'opening' => ['opening_amount' => '0', 'cash_source_ids' => []]],
            ['Idempotency-Key' => 'zero-public-open'])->assertOk()->assertJsonPath('cash_session.opening_amount', '0')->json();
        $source = CashSource::query()->sole();
        $this->assertSame('ZERO_OPENING_COUNT', $source->source_kind);
        $this->assertSame($opened['document_id'], $source->intended_shift_id);
        $this->assertSame('0', CashSourceUse::query()->sole()->amount);
        $reader = $this->adapterActor(['shifts.view']);
        $this->authenticateApiDevice($reader);
        $this->getJson('/api/v1/shifts/'.$opened['document_id'])->assertOk()->assertJsonMissingPath('data.cash_session');
        $this->getJson('/api/v1/shifts/current?site_id='.$this->site->id)->assertOk()->assertJsonMissingPath('data.cash_session');
        $this->getJson('/api/v1/shifts/opening-context?site_id='.$this->site->id)->assertForbidden();
        $this->authenticateApiDevice($this->actor);
        $this->getJson('/api/v1/shifts/'.$opened['document_id'])->assertOk()->assertJsonPath('data.cash_session.version', 1);
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'cash.view')->sole()->id);
        $this->getJson('/api/v1/shifts/'.$opened['document_id'])->assertOk()->assertJsonMissingPath('data.cash_session');
    }
}

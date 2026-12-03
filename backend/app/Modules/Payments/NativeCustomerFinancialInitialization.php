<?php

namespace App\Modules\Payments;

use App\Models\Customer;
use App\Models\CustomerFinancialProvenance;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableCutoverBatch;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Payments\Contracts\CustomerFinancialInitialization;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use LogicException;

final class NativeCustomerFinancialInitialization implements CustomerFinancialInitialization
{
    public function __construct(private PaymentRuntime $runtime, private Clock $clock, private CanonicalPayload $payloads, private AuditWriter $audit) {}

    public function beforeCreate(User $actor, ?string $siteId, CommandContext $command): CustomerCreationFinancialContext
    {
        $this->runtime->assertFull();
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Native customer initialization requires the catalog transaction.');
        }
        if ($siteId === null) {
            return new CustomerCreationFinancialContext;
        }
        $site = Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
        $setting = SitePaymentSetting::query()->where('site_id', $siteId)->lockForUpdate()->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::query()->whereKey($setting->cutover_batch_id)->lockForUpdate()->first();
        $state = $batch && $batch->site_id === $siteId && in_array($batch->state, ['PREPARING', 'LEGACY_FROZEN', 'ACTIVE'], true) ? $batch->state : 'NONE';
        $active = config('payments.enabled') === true && $site->is_active && $setting?->enabled && $state === 'ACTIVE' && $batch->activation_epoch_id !== null
            && $setting->activation_epoch_id === $batch->activation_epoch_id;
        // An inconsistent ACTIVE configuration is never a native-zero proof.
        if ($state === 'ACTIVE' && ! $active) {
            $state = 'NONE';
        }
        if (Shift::query()->where('site_id', $siteId)->where('operating_mode', 'STOCK_AND_CASH')->where('status', 'COUNTING')->lockForUpdate()->first() !== null) {
            throw new DomainError('SHIFT_COUNTING', 'Điểm đang kiểm đếm; chưa thể thay đổi tập tài khoản khách tại mốc chốt.');
        }
        $request = RequestResult::query()->where('operation', $command->operation)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $siteId)->firstOrFail();

        return new CustomerCreationFinancialContext($siteId, $state, $state === 'NONE' ? null : $batch->id, $active ? $batch->activation_epoch_id : null, $request->id);
    }

    public function afterCreate(User $actor, Customer $customer, CustomerCreationFinancialContext $observation, CommandContext $command): void
    {
        $this->runtime->assertFull();
        if (DB::transactionLevel() < 1 || ! $customer->wasRecentlyCreated) {
            throw new LogicException('Only the original native create can initialize financial provenance.');
        }
        if ($observation->siteId === null) {
            return;
        }
        if ($command->operation !== 'catalog.customers.save' || $command->actorUserId !== $actor->id || $command->siteId !== $observation->siteId
            || $observation->commandId === null) {
            throw new DomainError('CUSTOMER_FINANCIAL_PROVENANCE_CONFLICT', 'Chứng cứ tạo khách không thuộc lệnh đăng ký hiện tại.', 409);
        }
        $current = $this->beforeCreate($actor, $observation->siteId, $command);
        if ($current != $observation || RequestResult::query()->whereKey($observation->commandId)->whereNotNull('posted_at')->exists()) {
            throw new DomainError('CUSTOMER_FINANCIAL_PROVENANCE_CONFLICT', 'Trạng thái tài chính không còn khớp quan sát gốc của lệnh tạo khách.', 409);
        }
        $history = Sale::query()->where('customer_id', $customer->id)->where('site_id', $observation->siteId)
            ->whereHas('shift', fn ($query) => $query->where('operating_mode', 'STOCK_ONLY'))->orderBy('id')->pluck('id')->all();
        $proof = CustomerFinancialProvenance::query()->create([
            'customer_id' => $customer->id, 'site_id' => $observation->siteId,
            'origin' => $history === [] ? 'NATIVE_NEW' : 'PRE_CUTOVER_UNKNOWN', 'observed_financial_state' => $observation->state,
            'cutover_batch_id' => $observation->batchId, 'activation_epoch_id' => $observation->epochId,
            'creation_command_id' => $observation->commandId, 'created_by' => $actor->id, 'observed_at' => $this->clock->now(),
            'legacy_history_fingerprint' => $this->payloads->hash($history), 'source_note' => 'Native customer registration; financial state observed under site lock.',
        ]);
        $ready = $observation->state === 'ACTIVE' && $observation->epochId !== null && $history === [];
        if (CustomerSiteAccount::query()->where('customer_id', $customer->id)->where('site_id', $observation->siteId)->exists()) {
            throw new DomainError('CUSTOMER_FINANCIAL_PROVENANCE_CONFLICT', 'Khách hàng đã có lịch sử khởi tạo tại điểm bán.', 409);
        }
        $account = CustomerSiteAccount::query()->create([
            'customer_id' => $customer->id, 'site_id' => $observation->siteId, 'balance' => '0', 'version' => 1, 'last_sequence' => 0,
            'initialization_status' => $ready ? 'READY' : 'NOT_INITIALIZED', 'initialization_origin' => $ready ? 'NEW_CUSTOMER_ZERO' : null,
            'initialized_by' => $ready ? $actor->id : null, 'initialized_at' => $ready ? $this->clock->now() : null,
            'cutover_batch_id' => $ready ? $observation->batchId : null, 'native_provenance_id' => $ready ? $proof->id : null,
            'native_activation_epoch_id' => $ready ? $proof->activation_epoch_id : null,
            'native_provenance_origin' => $ready ? $proof->origin : null,
        ]);
        $this->audit->record($command, 'payments.customer.provenance.recorded', after: [
            'account_id' => $account->id, 'customer_id' => $customer->id, 'site_id' => $observation->siteId,
            'provenance_id' => $proof->id, 'observed_financial_state' => $proof->observed_financial_state,
            'cutover_batch_id' => $proof->cutover_batch_id, 'activation_epoch_id' => $proof->activation_epoch_id,
            'initialization_status' => $account->initialization_status, 'initialization_origin' => $account->initialization_origin,
        ], documentId: $account->id);
    }
}

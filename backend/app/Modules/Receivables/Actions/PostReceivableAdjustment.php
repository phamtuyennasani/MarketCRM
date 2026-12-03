<?php

namespace App\Modules\Receivables\Actions;

use App\Models\CustomerSiteAccount;
use App\Models\ReceivableAdjustment;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Receivables\ReceivableData;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

final class PostReceivableAdjustment
{
    public const string OPERATION = 'receivables.adjustment.post';

    public function __construct(private CommandRunner $commands, private PaymentRuntime $runtime, private Access $access, private PostEntry $entries, private AuditWriter $audit, private Clock $clock) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $data = ReceivableData::adjustment($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
            $this->access->authorize($actor, 'receivables.adjust', $data['site_id']);
            $site = Site::query()->whereKey($data['site_id'])->lockForUpdate()->firstOrFail();
            if (! $site->is_active) {
                throw new DomainError('RECEIVABLE_SITE_INACTIVE', 'Điểm bán không còn hoạt động.', 409);
            }
            $this->runtime->active($site->id);
            $shift = Shift::query()->whereKey($data['expected_shift_id'])->lockForUpdate()->firstOrFail();
            if ($shift->site_id !== $site->id || $shift->status !== 'OPEN' || $shift->operating_mode !== 'STOCK_AND_CASH') {
                throw new DomainError('RECEIVABLE_SHIFT_INVALID', 'Điều chỉnh cần đúng ca tiền đang mở.', 409);
            }
            $account = CustomerSiteAccount::query()->whereKey($data['account_id'])->where('site_id', $site->id)->lockForUpdate()->firstOrFail();
            if ($account->version !== $data['version']) {
                throw new DomainError('RECEIVABLE_VERSION_CONFLICT', 'Tài khoản đã thay đổi. Hãy đọc lại số dư.', 409);
            }
            if ($account->initialization_status !== 'READY') {
                throw new DomainError('RECEIVABLE_NOT_INITIALIZED', 'Chưa xác nhận nợ đầu của khách tại điểm này.', 409);
            }
            if (ReceivableAdjustment::query()->where('site_id', $site->id)->where('code', $data['code'])->exists()) {
                throw new DomainError('RECEIVABLE_ADJUSTMENT_CODE_CONFLICT', 'Mã điều chỉnh đã tồn tại tại điểm bán.', 409);
            }
            $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
            $source = ReceivableAdjustment::query()->create([
                'code' => $data['code'], 'account_id' => $account->id, 'customer_id' => $account->customer_id, 'site_id' => $site->id,
                'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'signed_amount' => $data['signed_amount'],
                'reason' => $data['reason'], 'source_reference' => $data['source_reference'], 'status' => 'POSTING',
                'approver_id' => $actor->id, 'approved_at' => $this->clock->now(), 'posted_by' => $actor->id,
                'posted_at' => $this->clock->now(), 'request_result_id' => $request->id,
            ]);
            $entry = $this->entries->post($actor, 'RECEIVABLE_ADJUSTMENT', $source->id);
            $source->fill(['status' => 'POSTED'])->save();
            $account->refresh();
            $result = ['type' => 'RECEIVABLE_ADJUSTMENT', 'document_id' => $source->id, 'adjustment_id' => $source->id,
                'account_id' => $account->id, 'customer_id' => $account->customer_id, 'site_id' => $site->id, 'entry_id' => $entry->id,
                'version' => $account->version, 'balance' => $account->balance, 'last_sequence' => $account->last_sequence,
                'initialization_status' => $account->initialization_status, 'posted_at' => $source->posted_at->format('Y-m-d\TH:i:s.u\Z')];
            $this->audit->record($context, 'receivables.adjustment.posted', after: $result, documentId: $source->id);

            return $result;
        }, fn () => $this->access->authorize($actor, 'payments.view', $data['site_id']));
    }
}

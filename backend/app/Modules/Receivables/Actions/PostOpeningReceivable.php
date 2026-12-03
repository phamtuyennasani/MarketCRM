<?php

namespace App\Modules\Receivables\Actions;

use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\LegacyOpeningBasis;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Receivables\ReceivableData;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

final class PostOpeningReceivable
{
    public const string OPERATION = 'receivables.opening.post';

    public function __construct(private CommandRunner $commands, private PaymentRuntime $runtime, private LegacyOpeningBasis $basis, private Access $access, private PostEntry $entries, private AuditWriter $audit, private Clock $clock) {}

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $data = ReceivableData::opening($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
            $this->access->authorize($actor, 'receivables.initialize', $data['site_id']);
            $site = Site::query()->whereKey($data['site_id'])->lockForUpdate()->firstOrFail();
            if (! $site->is_active) {
                throw new DomainError('RECEIVABLE_SITE_INACTIVE', 'Điểm bán không còn hoạt động.', 409);
            }
            $batch = $this->basis->locked($site->id, $data['cutover_batch_id']);
            if ($batch->version !== $data['batch_version'] || $batch->legacy_basis_fingerprint !== $data['legacy_basis_fingerprint']
                || $batch->final_cutoff_at?->format('Y-m-d\TH:i:s.u\Z') !== $data['cutoff_at']) {
                throw new DomainError('RECEIVABLE_LEGACY_BASIS_CHANGED', 'Đợt chuyển sổ đã thay đổi. Hãy kiểm tra lại mốc và căn cứ.', 409);
            }
            $customer = Customer::query()->whereKey($data['customer_id'])->firstOrFail();
            $account = CustomerSiteAccount::query()->where('customer_id', $customer->id)->where('site_id', $site->id)->lockForUpdate()->first();
            if (($account->version ?? 0) !== $data['version']) {
                throw new DomainError('RECEIVABLE_VERSION_CONFLICT', 'Tài khoản đã thay đổi. Hãy đọc lại số dư.', 409);
            }
            $account ??= CustomerSiteAccount::query()->create(['customer_id' => $customer->id, 'site_id' => $site->id,
                'balance' => '0', 'version' => 1, 'last_sequence' => '0', 'initialization_status' => 'NOT_INITIALIZED']);
            if ($account->initialization_status !== 'NOT_INITIALIZED' || OpeningReceivable::query()->where('account_id', $account->id)->exists()) {
                throw new DomainError('RECEIVABLE_ALREADY_INITIALIZED', 'Tài khoản đã xác nhận nợ đầu; không được khởi tạo lần nữa.', 409);
            }
            if (OpeningReceivable::query()->where('site_id', $site->id)->where('code', $data['code'])->exists()) {
                throw new DomainError('RECEIVABLE_OPENING_CODE_CONFLICT', 'Mã chứng từ nợ đầu đã tồn tại tại điểm bán.', 409);
            }
            $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
            $opening = OpeningReceivable::query()->create([
                'code' => $data['code'], 'account_id' => $account->id, 'customer_id' => $customer->id, 'site_id' => $site->id,
                'cutover_batch_id' => $batch->id, 'cutoff_at' => $batch->final_cutoff_at,
                'legacy_basis_fingerprint' => $batch->legacy_basis_fingerprint, 'opening_amount' => $data['opening_amount'],
                'source_note' => $data['source_note'], 'status' => 'POSTING', 'posted_by' => $actor->id, 'posted_at' => $this->clock->now(),
                'request_result_id' => $request->id,
            ]);
            $entry = $this->entries->post($actor, 'OPENING_RECEIVABLE', $opening->id);
            $opening->fill(['status' => 'POSTED'])->save();
            $account->refresh();
            $result = ['type' => 'OPENING_RECEIVABLE', 'document_id' => $opening->id, 'opening_receivable_id' => $opening->id,
                'account_id' => $account->id, 'customer_id' => $customer->id, 'site_id' => $site->id, 'entry_id' => $entry->id,
                'version' => $account->version, 'balance' => $account->balance, 'last_sequence' => $account->last_sequence,
                'initialization_status' => $account->initialization_status, 'posted_at' => $opening->posted_at->format('Y-m-d\TH:i:s.u\Z')];
            $this->audit->record($context, 'receivables.opening.posted', after: $result, documentId: $opening->id);

            return $result;
        }, fn () => $this->access->authorize($actor, 'payments.view', $data['site_id']));
    }
}

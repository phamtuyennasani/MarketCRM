<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\TransferCompensationConfirmation;
use App\Models\TransferCompensationPosting;
use App\Models\TransferDiscrepancy;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Transfers\Data\TransferCompensationData;
use App\Modules\Transfers\Notifications\TransferCompensationNotifications;
use App\Modules\Transfers\Services\TransferCompensationFacts;
use App\Modules\Transfers\Services\TransferCompensationLedger;
use App\Modules\Transfers\Services\TransferCompensationOrigin;
use App\Modules\Transfers\Services\TransferCompensationPreparation;
use App\Modules\Transfers\Services\TransferCompensationToken;
use App\Modules\Transfers\Services\TransferInspectionWriter;
use App\Modules\Transfers\Services\TransferLineState;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class TransferCompensationCommands
{
    public function __construct(private CommandRunner $commands, private TransferCompensationPreparation $preparation,
        private TransferCompensationFacts $facts, private TransferCompensationToken $tokens, private TransferCompensationLedger $ledger, private TransferCompensationOrigin $origins,
        private PostStockEvent $stock, private TransferInspectionWriter $inspections, private TransferLineState $state,
        private TransferCompensationNotifications $notifications, private TransfersAccess $reads, private AuditWriter $audit, private Clock $clock) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, ?string $caseId, string $key, array $input, string $kind): array
    {
        Validator::make(['transfer_id' => $transferId, 'compensation_id' => $caseId], ['transfer_id' => ['required', 'uuid'],
            'compensation_id' => $kind === 'CREATE' ? ['nullable', 'prohibited'] : ['required', 'uuid']])->validate();
        $data = TransferCompensationData::command($input, $kind);
        $operation = match ($kind) {
            'CREATE' => 'transfers.compensation.create', 'CONFIRM' => 'transfers.compensation.confirm',
            'RESOLVE' => 'transfers.compensation.resolve', 'CANCEL' => 'transfers.compensation.cancel',
            default => throw new InvalidArgumentException('Unsupported compensation command.'),
        };
        $context = new CommandContext($actor->id, $operation, $key, $data['site_id']);

        return $this->commands->run($context, ['transfer_id' => $transferId, 'compensation_id' => $caseId, 'data' => $data],
            function () use ($actor, $transferId, $caseId, $context, $data, $kind): array {
                $prepared = $this->preparation->scope($actor, $transferId, $caseId, $data['site_id'], $data['version'], lock: true);
                $case = $prepared['case'];
                if ($case !== null && $case->status !== 'WAITING') {
                    throw new DomainError('TRANSFER_COMPENSATION_STATE_INVALID', 'Hồ sơ không còn ở trạng thái chờ xử lý.');
                }
                try {
                    $result = match ($kind) {
                        'CREATE' => $this->create($actor, $prepared['transfer'], $data),
                        'CONFIRM' => $this->confirm($actor, $prepared['transfer'], $case, $data),
                        'RESOLVE' => $this->resolve($actor, $prepared['transfer'], $case, $data, $context),
                        'CANCEL' => $this->cancel($actor, $prepared['transfer'], $case, $data),
                    };
                } catch (OverflowException) {
                    throw ValidationException::withMessages(['qty' => 'Lượng bù vượt giới hạn lưu. Toàn bộ chuỗi chưa được ghi.']);
                }
                $this->audit->record($context, $context->operation, after: $result, documentId: $result['document_id']);

                return $result;
            }, fn (array $result) => $this->reads->view($actor, Transfer::query()->whereKey($result['transfer_id'])->firstOrFail()));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function create(User $actor, Transfer $transfer, array $data): array
    {
        $excess = TransferDiscrepancy::query()->whereKey($data['discrepancy_id'])->where('transfer_id', $transfer->id)
            ->where('type', 'EXCESS')->lockForUpdate()->firstOrFail();
        if (TransferCompensation::query()->where('transfer_line_id', $excess->transfer_line_id)->where('code', $data['code'])->exists()) {
            throw new DomainError('TRANSFER_COMPENSATION_CODE_CONFLICT', 'Mã đối soát đã được dùng cho dòng điều chuyển này.');
        }
        if ($excess->status !== 'OPEN' || Quantity::of($excess->unresolved_qty)->compareTo(Quantity::of($data['qty'])) < 0) {
            throw new DomainError('TRANSFER_COMPENSATION_QTY_EXCEEDED', 'Phần chênh thừa chưa xử lý không còn đủ lượng.');
        }
        $case = new TransferCompensation(['code' => $data['code'], 'mode' => $data['mode'], 'transfer_id' => $transfer->id,
            'transfer_line_id' => $excess->transfer_line_id, 'discrepancy_id' => $excess->id, 'lot_id' => $excess->lot_id,
            'product_id' => $excess->product_id, 'source_site_id' => $transfer->source_site_id, 'destination_site_id' => $transfer->destination_site_id,
            'site_id' => $data['site_id'], 'correction_of_line_id' => $data['correction_of_line_id'], 'qty' => $data['qty'],
            'receipt_condition' => $data['receipt_condition'], 'plan_version' => 1, 'version' => 1, 'status' => 'WAITING', 'wait_reasons' => [],
            'created_by' => $actor->id, 'reason' => $data['reason']]);
        if ($case->mode === 'COUNT_CORRECTION' && ! ($this->origins->read($transfer, $case, lock: true)['valid'] ?? false)) {
            throw new DomainError('TRANSFER_COMPENSATION_ORIGIN_INVALID', 'Cần dòng kiểm kê giảm SELLABLE đã ghi sổ, đúng nguồn, sản phẩm và lô của chuyến.');
        }
        $case->save();
        $facts = $this->facts->read($transfer, $case, lock: true);
        if ($case->mode === 'COUNT_CORRECTION' && ! ($facts['source_facts']['origin']['valid'] ?? false)) {
            throw new DomainError('TRANSFER_COMPENSATION_ORIGIN_INVALID', 'Cần dòng kiểm kê giảm SELLABLE đã ghi sổ, đúng nguồn, sản phẩm và lô của chuyến.');
        }
        $this->waiting($case, $facts);
        $this->notifications->created($case);

        return $this->result($transfer, $case, $data['site_id']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function confirm(User $actor, Transfer $transfer, TransferCompensation $case, array $data): array
    {
        $endpoint = $data['site_id'] === $case->source_site_id ? 'SOURCE' : 'DESTINATION';
        if (! $this->facts->canConfirm($actor, $case, $endpoint)) {
            throw new AuthorizationException('Bạn không có đủ quyền xác nhận căn cứ của đầu này.');
        }
        $facts = $this->facts->read($transfer, $case, lock: true);
        $fingerprint = $facts[$endpoint === 'SOURCE' ? 'source_fingerprint' : 'destination_fingerprint'];
        if (! hash_equals($fingerprint, $data['basis_fingerprint'])) {
            throw new DomainError('TRANSFER_COMPENSATION_BASIS_CHANGED', 'Căn cứ của đầu này đã thay đổi. Hãy đọc lại trước khi xác nhận.');
        }
        $sequence = ($facts['confirmations'][$endpoint]->sequence ?? 0) + 1;
        if ($sequence > 4294967295) {
            throw new DomainError('TRANSFER_VERSION_LIMIT', 'Số lần xác nhận đã vượt giới hạn lưu.', 422);
        }
        $confirmation = TransferCompensationConfirmation::query()->create(['compensation_id' => $case->id, 'endpoint' => $endpoint,
            'site_id' => $data['site_id'], 'plan_version' => $case->plan_version, 'sequence' => $sequence,
            'basis_fingerprint' => $fingerprint, 'confirmed_by' => $actor->id, 'confirmed_at' => $this->clock->now(), 'proof_note' => $data['proof_note']]);
        $this->waiting($case, $this->facts->read($transfer, $case, lock: true));
        $this->notifications->confirmed($confirmation);

        return [...$this->result($transfer, $case, $data['site_id'], $confirmation->id, 'TRANSFER_COMPENSATION_CONFIRMATION'),
            'confirmation_id' => $confirmation->id];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolve(User $actor, Transfer $transfer, TransferCompensation $case, array $data, CommandContext $context): array
    {
        // Intent and TTL must be valid even when an endpoint has become unready.
        $expectedHash = $this->tokens->intent($actor, $case, $data['site_id'], $data['preview_token']);
        $facts = $this->facts->read($transfer, $case, lock: true);
        if ($facts['wait_reasons'] !== []) {
            $this->waiting($case, $facts);

            return $this->result($transfer, $case, $data['site_id']);
        }
        $snapshot = $this->tokens->snapshot($case, $facts);
        $this->tokens->current($expectedHash, $snapshot);
        $this->versionCapacity($case->version);
        $this->versionCapacity($transfer->version);
        $case->fill(['status' => 'POSTING', 'wait_reasons' => [], 'applied_by' => $actor->id,
            'applied_at' => $this->clock->now(), 'posting_snapshot' => $snapshot])->save();
        $receipt = null;
        foreach ($this->ledger->stages($case) as $stage) {
            $endpoint = $stage === 'SUPPLEMENT_RECEIPT' ? 'DESTINATION' : 'SOURCE';
            $shift = $facts['shifts'][$endpoint];
            $confirmer = User::query()->whereKey($facts['confirmations'][$endpoint]->confirmed_by)->firstOrFail();
            $posting = TransferCompensationPosting::query()->create(['code' => 'BT-'.$this->clock->now()->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12)),
                'compensation_id' => $case->id, 'transfer_id' => $transfer->id, 'stage' => $stage, 'status' => 'POSTING', 'version' => 1,
                'source_confirmation_id' => $facts['confirmations']['SOURCE']->id, 'destination_confirmation_id' => $facts['confirmations']['DESTINATION']->id,
                'site_id' => $shift->site_id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
                'qty' => $case->qty, 'condition' => $stage === 'SUPPLEMENT_RECEIPT' ? $case->receipt_condition : 'SELLABLE',
                'created_by' => $actor->id, 'posted_by' => $confirmer->id, 'posted_at' => $this->clock->now()]);
            $this->stock->post($confirmer, TransferCompensationLedger::TYPES[$stage], 'TRANSFER_COMPENSATION_POSTING', $posting->id,
                hash('sha256', $context->operation.'|'.$context->requestKey.'|'.$posting->id), $this->ledger->lines($case, $stage, $shift));
            $posting->fill(['status' => 'POSTED'])->save();
            if ($stage === 'SUPPLEMENT_RECEIPT') {
                $receipt = $posting;
            }
        }
        $case->fill(['status' => 'POSTED', 'version' => $case->version + 1])->save();
        if ($receipt === null) {
            throw new \LogicException('The compensation plan must end with a supplementary receipt.');
        }
        $this->inspections->compensated($receipt);
        $state = $this->state->read($transfer, lock: true);
        $transfer->fill(['version' => $transfer->version + 1, 'status' => $state['derived_status']])->save();
        $this->notifications->posted($case);

        return $this->result($transfer, $case, $data['site_id']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function cancel(User $actor, Transfer $transfer, TransferCompensation $case, array $data): array
    {
        $this->versionCapacity($case->version);
        $case->fill(['status' => 'CANCELLED', 'version' => $case->version + 1, 'wait_reasons' => [], 'cancelled_by' => $actor->id,
            'cancelled_at' => $this->clock->now(), 'cancellation_reason' => $data['reason']])->save();
        $this->notifications->cancelled($case);

        return $this->result($transfer, $case, $data['site_id']);
    }

    /** @param array<string, mixed> $facts */
    private function waiting(TransferCompensation $case, array $facts): void
    {
        $case->fill(['wait_reasons' => $facts['wait_reasons']])->save();
    }

    private function versionCapacity(int $version): void
    {
        if ($version >= 4294967295) {
            throw new DomainError('TRANSFER_VERSION_LIMIT', 'Phiên bản đã vượt giới hạn tiếp tục.', 422);
        }
    }

    /** @return array<string, mixed> */
    private function result(Transfer $transfer, TransferCompensation $case, string $siteId, ?string $documentId = null, string $type = 'TRANSFER_COMPENSATION'): array
    {
        $postings = $case->postings()->where('status', 'POSTED')->orderBy('created_at')->orderBy('id')->get();
        $events = StockEvent::query()->where('source_document_type', 'TRANSFER_COMPENSATION_POSTING')->whereIn('source_document_id', $postings->modelKeys())
            ->orderBy('created_at')->orderBy('id')->pluck('id')->all();

        return ['document_id' => $documentId ?? $case->id, 'type' => $type, 'compensation_id' => $case->id, 'transfer_id' => $transfer->id,
            'site_id' => $siteId, 'version' => $case->version, 'transfer_version' => $transfer->version, 'status' => $case->status,
            'wait_reasons' => $case->wait_reasons, 'posting_ids' => $postings->modelKeys(), 'stock_event_ids' => $events,
            'posted_at' => $case->status === 'POSTED' ? $case->applied_at?->format('Y-m-d\TH:i:s.u\Z') : null];
    }
}

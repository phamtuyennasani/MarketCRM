<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\RefundTerminalPayload;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Errors\DomainError;

final class RefundTerminalReplay
{
    public function __construct(private Access $access, private RefundResultLookup $lookup, private ReadSnapshot $snapshots) {}

    /** Called inside the owning command transaction; terminal source proof remains mandatory.
     * @return array<string,mixed>|null
     */
    public function find(User $actor, PayoutConfirmationData|PayoutCancellationData $input): ?array
    {
        $intent = RefundPayoutIntent::query()->select(['id', 'site_id', 'status'])->whereKey($input->values['payout_intent_id'])->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $intent->site_id);
        // A current Site read also covers the case where this request waited for another cashier command.
        Site::query()->whereKey($intent->site_id)->lockForUpdate()->firstOrFail();
        $terminal = $this->snapshots->run(fn (): bool => RefundPayoutIntent::on('mysql_report')->whereKey($intent->id)
            ->where('status', '!=', 'PENDING_CONFIRMATION')->exists());
        if (! $terminal) {
            return null;
        }
        $intent = RefundPayoutIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();
        $cancel = $input instanceof PayoutCancellationData;
        $operation = $cancel ? RefundCommandResult::CANCEL : RefundCommandResult::POST;
        if ($intent->status !== ($cancel ? 'CANCELLED' : 'POSTED')) {
            throw new DomainError('REFUND_INTENT_FINALIZED', 'Lần giao tiền đã kết thúc theo cách khác. Xem kết quả đã ghi.', 409);
        }
        $source = $cancel ? $intent : RefundPayout::query()->whereKey($intent->payout_id)->lockForUpdate()->firstOrFail();
        $owner = $cancel ? $intent->cancelled_by : $intent->cashier_id;
        if ($owner !== $actor->id) {
            throw new DomainError('REFUND_CASHIER_MISMATCH', 'Kết quả giao tiền thuộc người xử lý đã ghi nhận.', 403);
        }
        $permission = $cancel && $intent->cashier_id !== $actor->id ? 'refund.approve' : 'refund.pay';
        if ($cancel && ! $this->access->allows($actor, $permission, $intent->site_id)) {
            $permission = 'refund.approve';
        }
        $this->access->authorize($actor, $permission, $intent->site_id);
        if (! Guard::same($input->payload(), RefundTerminalPayload::fromSourceFacts($source->attributesToArray(), $operation))) {
            throw new DomainError('REFUND_INTENT_FACTS_CHANGED', 'Nội dung xác nhận khác kết quả đã ghi. Giữ mã lần giao và đối chiếu.', 409);
        }
        $result = RefundCommandResult::fromSourceFacts($source->attributesToArray(), $operation);
        $claimId = $source instanceof RefundPayout ? $source->request_result_id : $intent->finalize_request_result_id;
        Guard::check(is_string($claimId), 'REFUND_TERMINAL_CLAIM');

        return $this->lookup->read($actor, $operation, $intent->site_id, $claimId, $result);
    }
}

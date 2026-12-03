<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\User;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Math\CorrectionError;
use App\Modules\Payments\Corrections\Math\CorrectionPlan;
use App\Modules\Payments\Corrections\Math\PostingLimits;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;

/** Internal preparation: validates every stored counter and projection before any financial write. */
final class CorrectionPreparation
{
    public function __construct(private PrepareCorrectionPlan $plans, private PostingLimits $limits) {}

    /** @return array<string,mixed> */
    public function prepare(User $actor, CorrectionRequestData $request, CorrectionContext $context, int $workflowVersion = 1): array
    {
        $posting = $context->manifest($actor, $request);
        $plan = $this->plans->prepare($context->source, $request, $posting);
        $sameCash = $context->receipt->cash_session_id === $context->cash->id;
        if ($plan['money']['paid'] !== $context->source->body['money']['paid'] || $plan['money']['credit'] !== $context->source->body['money']['credit']) {
            foreach ($context->returnDecisions as $decision) {
                if ($decision['debt_cancel_amount'] !== '0' || $decision['paid_amount'] !== '0' || $decision['reserved_amount'] !== '0') {
                    throw new DomainError('REFUND_LINKED_RECONCILIATION_REQUIRED', 'Đơn đã giảm nợ hoặc có tiền hoàn đang giao/đã chi. Cần xử lý đối chiếu liên kết trước khi đổi căn cứ thanh toán.', 409);
                }
            }
        }
        if ($sameCash && $plan['retained_delta'] !== '0' && $context->reservations !== null) {
            $reservation = $context->reservations->body;
            if (BigInteger::of($context->cash->posted_balance)->plus($plan['retained_delta'])->isLessThan($reservation['reserved_amount'])) {
                throw new DomainError('REFUND_CASH_INSUFFICIENT', 'Phần quỹ đang dành để giao hoàn phải được giữ đủ.', 409);
            }
            if (BigInteger::of($context->cash->version)->plus($reservation['pending_count'] + 1)->isGreaterThan(4294967295)) {
                throw new DomainError('REFUND_COUNTER_LIMIT', 'Phiên quỹ cần giữ đủ lượt hoàn tất cho các lần giao đang chờ.', 422);
            }
        }
        $accounts = [];
        foreach ($context->accounts as $account) {
            $accounts[$account->id] = ['version' => $account->version, 'sequence' => $account->last_sequence];
        }
        try {
            $limits = $this->limits->check(new CorrectionPlan([
                'cash_delta' => $plan['retained_delta'], 'account_effects' => $plan['effects'],
            ], array_keys($accounts)), [
                'source_version' => $context->source->body['source_version'], 'correction_version' => $workflowVersion,
                'apply_cash_projection' => $sameCash, 'cash_balance' => $context->cash->posted_balance,
                'cash_version' => $context->cash->version, 'cash_sequence' => $context->cash->last_sequence, 'accounts' => $accounts,
            ]);
        } catch (CorrectionError $error) {
            throw new DomainError($error->errorCode, 'Bản sửa vượt giới hạn tài khoản, quỹ hoặc phiên bản. Chưa có giao dịch được ghi.',
                $error->httpStatus, ['field' => $error->field]);
        }

        return [...$plan, 'limits' => $limits, 'cash_projection_applied' => $sameCash && $plan['retained_delta'] !== '0'];
    }
}

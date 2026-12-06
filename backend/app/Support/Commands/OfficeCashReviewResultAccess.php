<?php

declare(strict_types=1);

namespace App\Support\Commands;

use App\Models\CashFundMovement;
use App\Models\User;
use App\Modules\Payments\CashClose\Services\CashCloseResultLookup;
use App\Modules\Payments\CashClose\Services\CashFundMovementResultLookup;
use App\Support\Errors\DomainError;
use Illuminate\Support\Str;

/** Office-only final authorization after the native historical result has been proven. */
final readonly class OfficeCashReviewResultAccess
{
    public const array OPERATIONS = ['cash.counts.approve', 'cash.counts.return', 'cash.fund-movements.confirm'];

    public function __construct(private CashCloseResultLookup $counts, private CashFundMovementResultLookup $movements) {}

    /** @param array<string,mixed> $result */
    public function assertCurrent(User $actor, array $result): void
    {
        $operation = $result['operation'] ?? null;
        if (! in_array($operation, self::OPERATIONS, true)) {
            return;
        }
        $siteId = $result['site_id'] ?? null;
        $id = $result['document_id'] ?? null;
        if (! is_string($siteId) || ! Str::isUuid($siteId) || ! is_string($id) || ! Str::isUuid($id)) {
            throw $this->missing();
        }
        if ($operation !== 'cash.fund-movements.confirm') {
            $this->counts->authorize($actor, $siteId, $operation);

            return;
        }
        // Re-read the party relationship on primary, after the report snapshot.
        // A related cash.remit reader need not have global cash.view.
        $source = CashFundMovement::query()->whereKey($id)->where('site_id', $siteId)->first();
        if ($source === null) {
            throw $this->missing();
        }
        $this->movements->authorize($actor, $siteId, $source);
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ mã yêu cầu để tra cứu.', 404);
    }
}

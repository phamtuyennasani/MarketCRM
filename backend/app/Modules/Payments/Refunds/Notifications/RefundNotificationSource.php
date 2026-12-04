<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Notifications;

use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Typed full source proof, with only the actual owning command allowed to prove its pending transition. */
final class RefundNotificationSource
{
    /** @param array<string,mixed> $ref
     * @param  list<string>|null  $sites
     */
    public static function read(string $type, array $ref, ?array $sites = null, ?CommandContext $context = null): ReturnFinancialResolution|RefundObligation|null
    {
        $version = match ($type) {
            RefundNotifications::REQUESTED, RefundNotifications::AVAILABLE => 1,
            RefundNotifications::APPROVED => 2,
            default => 0,
        };
        if ($version === 0 || count($ref) !== 2
            || ! is_string($ref['id'] ?? null) || ! Str::isUuid($ref['id']) || ($ref['version'] ?? null) !== $version) {
            return null;
        }
        if ($context !== null && DB::transactionLevel() < 1) {
            return null;
        }
        try {
            return $context === null
                ? app(ReadSnapshot::class)->run(fn () => self::proven($type, $ref['id'], $sites, null))
                : self::proven($type, $ref['id'], $sites, $context);
        } catch (DomainError|ModelNotFoundException) {
            return null;
        }
    }

    /** @param list<string>|null $sites */
    private static function proven(string $type, string $id, ?array $sites, ?CommandContext $context): ReturnFinancialResolution|RefundObligation|null
    {
        $connection = $context === null ? 'mysql_report' : 'mysql';
        if ($type === RefundNotifications::AVAILABLE) {
            $source = RefundObligation::on($connection)->find($id);
            if ($source === null || ($sites !== null && $sites !== [$source->site_id])) {
                return null;
            }
            $state = app(RefundObligationState::class);
            $context === null ? $state->read($source->id, $connection) : $state->assertPosting($source->id, $context, $connection);

            return $source;
        }
        $source = ReturnFinancialResolution::on($connection)->find($id);
        if ($source === null || ($sites !== null && $sites !== [$source->site_id])) {
            return null;
        }
        $state = app(ReturnFinancialState::class);
        if ($context === null) {
            $state->read($source->id, $connection);
        } elseif ($type === RefundNotifications::APPROVED) {
            $allowedOperation = $source->settlement_policy === 'DEBT_FIRST'
                ? ReceiveSaleReturn::OPERATION
                : RefundCommandResult::APPROVE;
            if ($context->operation !== $allowedOperation || $source->approved_by !== $context->actorUserId) {
                return null;
            }
            $state->assertPosting($source->id, $context, $connection);
        } else {
            if ($source->status !== 'PENDING_REVIEW' || $source->version !== 1 || $source->created_by !== $context->actorUserId
                || $source->site_id !== $context->siteId) {
                return null;
            }
            $auto = $context->operation === ($source->source_kind === 'RETURN' ? 'sales.return.receive' : 'sales.void');
            if (! $auto && $context->operation !== RefundCommandResult::REGISTER) {
                return null;
            }
            $state->assertPosting($source->id, $context, $connection);
        }
        if ($type === RefundNotifications::APPROVED && ($source->version !== 2 || ! in_array($source->status, ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true))) {
            return null;
        }

        return $source;
    }
}

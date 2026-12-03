<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Notifications;

use App\Models\CashHandover;
use App\Models\CashHandoverReceipt;
use App\Models\CashHandoverResolution;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CashHandoverNotificationSource
{
    /** @param array<string,mixed> $ref
     * @param  list<string>|null  $sites
     * @return array{source:CashHandover|CashHandoverReceipt|CashHandoverResolution,graph:array<string,mixed>}|null
     */
    public static function read(string $type, array $ref, ?array $sites = null, ?CommandContext $context = null): ?array
    {
        if (config('crm.schema_profile') !== 'full' || count($ref) !== 2 || ! is_string($ref['id'] ?? null)
            || ! Str::isUuid($ref['id']) || ! is_int($ref['version'] ?? null) || $ref['version'] < 1
            || ! in_array($type, CashHandoverNotifications::TYPES, true) || ($context !== null && DB::transactionLevel() < 1)) {
            return null;
        }
        try {
            return $context === null
                ? app(ReadSnapshot::class)->run(fn (): ?array => self::prove($type, $ref, $sites, null))
                : self::prove($type, $ref, $sites, $context);
        } catch (DomainError|ModelNotFoundException) {
            return null;
        }
    }

    /** @param array<string,mixed> $ref
     * @param  list<string>|null  $sites
     * @return array{source:CashHandover|CashHandoverReceipt|CashHandoverResolution,graph:array<string,mixed>}|null
     */
    private static function prove(string $type, array $ref, ?array $sites, ?CommandContext $context): ?array
    {
        $connection = $context === null ? 'mysql_report' : 'mysql';
        $source = match ($type) {
            CashHandoverNotifications::SENT => CashHandover::on($connection)->whereKey($ref['id'])->first(),
            CashHandoverNotifications::RECEIVED => CashHandoverReceipt::on($connection)->whereKey($ref['id'])->first(),
            default => CashHandoverResolution::on($connection)->whereKey($ref['id'])->first(),
        };
        if ($source === null || ($sites !== null && $sites !== [$source->site_id])) {
            return null;
        }
        $operation = match ($type) {
            CashHandoverNotifications::SENT => 'cash.handovers.send',
            CashHandoverNotifications::RECEIVED => 'cash.handovers.receive',
            CashHandoverNotifications::DISCREPANCY => 'cash.handovers.dispute',
            default => 'cash.handovers.resolve',
        };
        $actor = $source instanceof CashHandover ? $source->sent_by
            : ($source instanceof CashHandoverReceipt ? $source->confirmed_by : $source->actor_id);
        if ($context !== null && ($context->operation !== $operation || $context->siteId !== $source->site_id || $context->actorUserId !== $actor)) {
            return null;
        }
        $header = $source instanceof CashHandover ? $source : CashHandover::on($connection)->whereKey($source->handover_id)->firstOrFail();
        $state = app(CashHandoverState::class);
        $graph = $context === null ? $state->read($header, $connection) : $state->assertPosting($header, $context, $connection);
        if ($source instanceof CashHandover) {
            if ($source->status !== 'SENT' || ($graph['handover']['sent_manifest']['sent_version'] ?? null) !== $ref['version']) {
                return null;
            }
        } elseif ($source instanceof CashHandoverReceipt) {
            if ($ref['version'] !== 1 || $source->version !== 1 || $source->status !== 'POSTED'
                || ! in_array($source->id, array_column($graph['receipts'], 'id'), true)) {
                return null;
            }
        } elseif ($ref['version'] !== 1 || $source->version !== 1
            || $source->resolution_kind !== ($type === CashHandoverNotifications::DISCREPANCY ? 'DISPUTE_ACK' : 'RESPONSIBILITY_DECISION')
            || ! in_array($source->id, array_column($graph['resolutions'], 'id'), true)) {
            return null;
        }

        return ['source' => $source, 'graph' => $graph];
    }
}

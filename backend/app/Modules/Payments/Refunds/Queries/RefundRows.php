<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Queries;

use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

/** Internal current/snapshot repository. All table/field names originate from server code. */
final class RefundRows
{
    public function __construct(private DatabaseManager $database) {}

    public function connection(string $connection): Connection
    {
        $db = $this->database->connection($connection);
        Guard::check($db->transactionLevel() > 0, 'REFUND_SNAPSHOT_REQUIRED');

        return $db;
    }

    /** @param array<string,mixed> $where
     * @param  array<string,list<string>>  $in
     * @return list<array<string,mixed>>
     */
    public function read(string $table, string $connection, array $where = [], array $in = [], bool $lock = false): array
    {
        $query = $this->connection($connection)->table($table);
        foreach ($where as $field => $value) {
            $query->where($field, $value);
        }
        foreach ($in as $field => $values) {
            $query->whereIn($field, $values);
        }

        return $this->query($query, $lock);
    }

    /** @return list<array<string,mixed>> */
    public function query(Builder $query, bool $lock = false): array
    {
        $rows = [];
        foreach ($query->orderBy('id')->when($lock, fn (Builder $builder): Builder => $builder->lockForUpdate())->get() as $row) {
            $rows[] = $this->normalize((array) $row);
        }

        return $rows;
    }

    /** @return array<string,mixed> */
    public function row(string $table, string $id, string $connection, bool $lock = false): array
    {
        Guard::check(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $id) === 1, 'REFUND_SOURCE_ID');
        $rows = $this->read($table, $connection, ['id' => $id], lock: $lock);
        Guard::check(count($rows) === 1, 'REFUND_SOURCE_MISSING');

        return $rows[0];
    }

    public function currentClaim(CommandContext $context, string $connection): CurrentRefundClaim
    {
        $rows = $this->read('request_results', $connection, ['operation' => $context->operation, 'request_key' => $context->requestKey], lock: true);
        Guard::check(count($rows) === 1, 'REFUND_CURRENT_CLAIM');

        return CurrentRefundClaim::fromRow($rows[0], $context);
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function normalize(array $row): array
    {
        foreach (['source_manifest', 'approval_manifest', 'normalized_approval', 'evidence_refs', 'result_payload', 'attachment_ids', 'groups_snapshot',
            'posting_manifest', 'before_manifest', 'after_manifest', 'normalized_requested_changes', 'create_manifest', 'finalization_manifest'] as $field) {
            if (isset($row[$field]) && is_string($row[$field])) {
                $row[$field] = json_decode($row[$field], true, flags: JSON_THROW_ON_ERROR);
            }
        }
        foreach (['version', 'source_version', 'effective_source_version', 'account_version_before', 'account_version_after', 'line_no',
            'basis_version', 'created_obligation_version_before', 'created_obligation_version_after', 'finalized_obligation_version_before',
            'finalized_obligation_version_after', 'obligation_version_before', 'obligation_version_after', 'cash_version_before', 'cash_version_after'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (int) $row[$field];
            }
        }
        foreach (['last_sequence', 'sequence', 'account_sequence_before', 'account_sequence_after', 'cash_sequence_before', 'cash_sequence_after'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (string) $row[$field];
            }
        }
        foreach (['confirmed_not_delivered', 'remainder_not_delivered', 'is_active', 'cash_projection_applied'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (bool) $row[$field];
            }
        }

        return $row;
    }
}

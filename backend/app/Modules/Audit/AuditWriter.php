<?php

namespace App\Modules\Audit;

use App\Models\AuditLog;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use Illuminate\Database\DatabaseManager;
use LogicException;

final class AuditWriter
{
    public function __construct(private DatabaseManager $database, private SecretRedactor $redactor, private Clock $clock) {}

    /** @param array<array-key, mixed> $before
     * @param  array<array-key, mixed>  $after
     */
    public function record(CommandContext $context, string $action, array $before = [], array $after = [], ?string $documentId = null): AuditLog
    {
        $connection = $this->database->connection();
        if ($connection->transactionLevel() < 1) {
            throw new LogicException('Audit records must be written inside the business transaction.');
        }

        $audit = new AuditLog;
        $audit->setConnection($connection->getName());
        $audit->fill([
            'actor_user_id' => $context->actorUserId,
            'site_id' => $context->siteId,
            'operation' => $context->operation,
            'request_key' => $context->requestKey,
            'action' => $action,
            'document_id' => $documentId,
            'before_data' => $this->redactor->redact($before),
            'after_data' => $this->redactor->redact($after),
            'recorded_at' => $this->clock->now(),
        ])->save();

        return $audit;
    }
}

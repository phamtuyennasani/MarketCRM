<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashHandover;
use App\Support\Commands\CommandContext;

/** Adds committed target-use presentation to the immutable allocation/receipt origin proof. */
final class CashHandoverState
{
    public function __construct(private CashHandoverOrigin $origin, private CashHandoverSourceProof $sources) {}

    /** @return array<string,mixed> */
    public function read(CashHandover $handover, string $connection = 'mysql_report', bool $lock = false): array
    {
        return $this->graph($handover, $connection, $lock);
    }

    /** @return array<string,mixed> */
    public function assertPosting(CashHandover $handover, CommandContext $context, string $connection = 'mysql'): array
    {
        return $this->graph($handover, $connection, true, $context);
    }

    /** @return array<string,mixed> */
    private function graph(CashHandover $handover, string $connection, bool $lock, ?CommandContext $context = null): array
    {
        $graph = $this->origin->read($handover->id, $connection, $lock, $context);
        $uses = [];
        foreach ($graph['receipts'] as $receipt) {
            foreach ($this->sources->uses($receipt, $connection, $lock) as $use) {
                $uses[] = $use;
            }
        }

        return [...$graph, 'source_uses' => $uses];
    }
}

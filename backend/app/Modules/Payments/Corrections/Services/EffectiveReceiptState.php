<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Sources\CorrectionChainProof;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Refunds\Services\RefundObligationState;
use App\Support\Commands\CommandContext;

final class EffectiveReceiptState
{
    public function __construct(private ReceiptGraphReader $graphs, private CorrectionChainProof $proof, private RefundObligationState $obligations) {}

    public function read(string $receiptId, string $connection = 'mysql_report', bool $lock = false): EffectiveReceiptSnapshot
    {
        return $this->compose($this->proof->read($this->graphs->read($receiptId, $connection, $lock)), $connection, $lock);
    }

    /** Internal immutable origin only; live obligation progression is a separate proof. */
    public function readProvenReceiptCreationOnly(string $receiptId, string $connection = 'mysql_report', bool $lock = false, ?int $sourceVersion = null): EffectiveReceiptSnapshot
    {
        $graph = $this->graphs->read($receiptId, $connection, $lock);

        return $sourceVersion === null ? $this->proof->read($graph) : $this->proof->readAtVersion($graph, $sourceVersion);
    }

    public function assertPostingCreationOnly(string $receiptId, CommandContext $context, string $connection = 'mysql'): EffectiveReceiptSnapshot
    {
        $claim = $this->graphs->currentClaim($context, $connection);

        return $this->proof->assertPosting($this->graphs->read($receiptId, $connection, true), $claim);
    }

    public function assertPosting(string $receiptId, CommandContext $context, string $connection = 'mysql'): EffectiveReceiptSnapshot
    {
        $claim = $this->graphs->currentClaim($context, $connection);

        return $this->compose($this->proof->assertPosting($this->graphs->read($receiptId, $connection, true), $claim), $connection, true, $context);
    }

    private function compose(EffectiveReceiptSnapshot $state, string $connection, bool $lock, ?CommandContext $context = null): EffectiveReceiptSnapshot
    {
        $current = [];
        $progression = [];
        foreach ($state->body['obligations'] as $creation) {
            $posting = $context !== null && $context->operation === CorrectionSourceProof::APPROVE
                && $creation['source_id'] === $state->body['latest_correction_id'];
            $obligation = $posting ? $this->obligations->assertPosting($creation['id'], $context, $connection)
                : ($context === null ? $this->obligations->read($creation['id'], $connection, $lock)
                    : $this->obligations->readWhilePostingCorrection($creation['id'], $context, $connection));
            $current[] = [...$obligation->creation, ...$obligation->current];
            $progression[] = $obligation->body();
        }

        return new EffectiveReceiptSnapshot($state->body, $state->persistedRoot, $current, $progression);
    }
}

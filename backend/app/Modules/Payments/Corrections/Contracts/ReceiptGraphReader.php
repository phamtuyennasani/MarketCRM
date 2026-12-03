<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Contracts;

use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Data\ReceiptGraph;
use App\Support\Commands\CommandContext;

/** Internal trusted repository, never a client-supplied graph or proof flag. */
interface ReceiptGraphReader
{
    public function read(string $receiptId, string $connection, bool $lock = false): ReceiptGraph;

    public function currentClaim(CommandContext $context, string $connection): CurrentCorrectionClaim;
}

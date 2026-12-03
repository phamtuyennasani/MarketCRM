<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Modules\Payments\Corrections\Contracts\ReceiptGraphReader;
use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Data\ReceiptGraph;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;

/** Historical pre-upgrade fixture has no money tables; fail before resolving any financial database adapter. */
final class LegacyReceiptGraphReader implements ReceiptGraphReader
{
    public function read(string $receiptId, string $connection, bool $lock = false): ReceiptGraph
    {
        throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Hồ sơ core chưa hỗ trợ sửa khoản thu.', 409);
    }

    public function currentClaim(CommandContext $context, string $connection): CurrentCorrectionClaim
    {
        throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Hồ sơ core chưa hỗ trợ sửa khoản thu.', 409);
    }
}

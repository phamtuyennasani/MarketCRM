<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Models\Shift;
use App\Models\User;
use App\Support\Commands\CommandContext;

interface ShiftCashOpening
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function canonicalInput(User $actor, array $input): array;

    /** @param array<string,mixed> $input */
    public function assertForMode(string $mode, array $input): void;

    /** Called inside the outer shifts.open transaction, after the shift is created.
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>|null
     */
    public function opened(User $actor, Shift $shift, array $input, CommandContext $context): ?array;

    /** @param array<string,mixed> $result */
    public function authorizeResult(User $actor, Shift $shift, array $result, CommandContext $context): void;
}

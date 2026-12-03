<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Actions;

use App\Models\User;
use App\Modules\Payments\Cutover\Data\PrepareCutoverData;
use App\Modules\Payments\Cutover\Services\CutoverCommands;

final class PrepareCutover
{
    public function __construct(private CutoverCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed> */
    public function handle(User $actor, string $key, array $input): array
    {
        return $this->commands->run($actor, $key, PrepareCutoverData::from($input));
    }
}

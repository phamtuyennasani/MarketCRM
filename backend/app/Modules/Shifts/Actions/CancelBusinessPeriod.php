<?php

namespace App\Modules\Shifts\Actions;

use App\Models\User;
use App\Modules\Shifts\ShiftCommands;

final class CancelBusinessPeriod
{
    public function __construct(private ShiftCommands $commands) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $data): array
    {
        return $this->commands->cancel($actor, $requestKey, $data);
    }
}

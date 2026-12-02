<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Sales\SaleCorrectionCommands;

final class AdjustSalePrice
{
    public const string OPERATION = 'sales.price-correction.post';

    public function __construct(private SaleCorrectionCommands $commands) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $saleId, string $requestKey, array $input): array
    {
        return $this->commands->handle($actor, $saleId, $requestKey, $input, 'PRICE');
    }
}

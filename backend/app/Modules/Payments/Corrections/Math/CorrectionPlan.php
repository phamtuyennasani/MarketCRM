<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Math;

final readonly class CorrectionPlan
{
    /** @param array<string,mixed> $values
     * @param  list<string>  $observedAccountIds
     */
    public function __construct(public array $values, public array $observedAccountIds = []) {}

    /** @return list<array{account_id:string,signed_amount:string,balance_before:string,balance_after:string}> */
    public function accountEffects(): array
    {
        return $this->values['account_effects'];
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return $this->values;
    }
}

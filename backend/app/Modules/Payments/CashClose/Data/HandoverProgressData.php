<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Modules\Payments\CashClose\Math\CalculationError;
use App\Modules\Payments\CashClose\Math\ExactMoney;
use Brick\Math\BigInteger;

final readonly class HandoverProgressData
{
    private function __construct(public string $sentAmount, public string $acceptedAmount, public string $documentedAmount) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        ExactMoney::fields($input, ['sent_amount', 'accepted_amount', 'documented_amount']);
        $sent = ExactMoney::input($input['sent_amount'], 'sent_amount');
        $accepted = ExactMoney::input($input['accepted_amount'], 'accepted_amount');
        $documented = ExactMoney::input($input['documented_amount'], 'documented_amount');
        if (BigInteger::of($accepted)->plus($documented)->isGreaterThan($sent)) {
            throw new CalculationError('HANDOVER_PREFIX_INCONSISTENT', 'accepted_amount');
        }

        return new self($sent, $accepted, $documented);
    }
}

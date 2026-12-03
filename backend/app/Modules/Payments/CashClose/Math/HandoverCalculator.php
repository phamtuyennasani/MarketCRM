<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Math;

use App\Modules\Payments\CashClose\Data\HandoverProgressData;
use Brick\Math\BigInteger;

final class HandoverCalculator
{
    /** @param array<string,mixed> $input
     * @return array{counted_amount:string,next_shift_amount:string,manager_amount:string,retained_amount:string,cash_delta:string}
     */
    public function allocate(array $input): array
    {
        $fields = ['counted_amount', 'next_shift_amount', 'manager_amount', 'retained_amount'];
        ExactMoney::fields($input, $fields);
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = ExactMoney::input($input[$field], $field);
        }
        $sum = BigInteger::of($values['next_shift_amount'])->plus($values['manager_amount'])->plus($values['retained_amount']);
        ExactMoney::result($sum, 'allocation_total');
        if (! $sum->isEqualTo($values['counted_amount'])) {
            throw new CalculationError('HANDOVER_ALLOCATION_MISMATCH', 'counted_amount');
        }

        return ['counted_amount' => $values['counted_amount'], 'next_shift_amount' => $values['next_shift_amount'],
            'manager_amount' => $values['manager_amount'], 'retained_amount' => $values['retained_amount'], 'cash_delta' => '0'];
    }

    /** Positive actual receipt only; destination/source eligibility and identity belong to the typed writer.
     * @return array{sent_amount:string,accepted_amount:string,documented_amount:string,outstanding_amount:string,resolved:bool,accepted_in_full:bool,cash_source_amount:string,cash_delta:string}
     */
    public function accept(HandoverProgressData $data, mixed $actual): array
    {
        $amount = $this->positive($actual, 'actual_received_amount');
        $this->withinOutstanding($data, $amount);

        return $this->plan($data, ExactMoney::result(BigInteger::of($data->acceptedAmount)->plus($amount), 'accepted_amount'),
            $data->documentedAmount, $amount);
    }

    /** A responsibility decision explains a shortage; it does not prove receipt of money.
     * @return array{sent_amount:string,accepted_amount:string,documented_amount:string,outstanding_amount:string,resolved:bool,accepted_in_full:bool,cash_source_amount:string,cash_delta:string}
     */
    public function documentResolution(HandoverProgressData $data, mixed $amount): array
    {
        $amount = $this->positive($amount, 'documented_resolution_amount');
        $this->withinOutstanding($data, $amount);

        return $this->plan($data, $data->acceptedAmount,
            ExactMoney::result(BigInteger::of($data->documentedAmount)->plus($amount), 'documented_amount'), '0');
    }

    private function positive(mixed $amount, string $field): string
    {
        $amount = ExactMoney::input($amount, $field);
        if ($amount === '0') {
            throw new CalculationError('POSITIVE_AMOUNT_REQUIRED', $field);
        }

        return $amount;
    }

    private function withinOutstanding(HandoverProgressData $data, string $amount): void
    {
        $outstanding = BigInteger::of($data->sentAmount)->minus($data->acceptedAmount)->minus($data->documentedAmount);
        if (BigInteger::of($amount)->isGreaterThan($outstanding)) {
            throw new CalculationError('HANDOVER_AMOUNT_EXCEEDS_OUTSTANDING', 'amount');
        }
    }

    /** @return array{sent_amount:string,accepted_amount:string,documented_amount:string,outstanding_amount:string,resolved:bool,accepted_in_full:bool,cash_source_amount:string,cash_delta:string} */
    private function plan(HandoverProgressData $data, string $accepted, string $documented, string $source): array
    {
        $outstanding = BigInteger::of($data->sentAmount)->minus($accepted)->minus($documented);

        return ['sent_amount' => $data->sentAmount, 'accepted_amount' => $accepted, 'documented_amount' => $documented,
            'outstanding_amount' => ExactMoney::result($outstanding, 'outstanding_amount'), 'resolved' => $outstanding->isZero(),
            'accepted_in_full' => BigInteger::of($accepted)->isEqualTo($data->sentAmount), 'cash_source_amount' => $source, 'cash_delta' => '0'];
    }
}

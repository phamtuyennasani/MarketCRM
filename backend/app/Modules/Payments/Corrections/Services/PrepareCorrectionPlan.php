<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Math\CalculateCorrection;
use App\Modules\Payments\Corrections\Math\CorrectionData;
use App\Modules\Payments\Corrections\Math\CorrectionError;
use App\Modules\Payments\Corrections\Support\CorrectionGuard as Guard;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;

/** Private adapter to the frozen pure draft. Public DTOs never supply debt/account/source facts. */
final class PrepareCorrectionPlan
{
    public function __construct(private CalculateCorrection $calculator) {}

    /**
     * @param  array<string,mixed>  $posting
     * @return array<string,mixed>
     */
    public function prepare(EffectiveReceiptSnapshot $state, CorrectionRequestData $request, array $posting): array
    {
        $before = $state->body;
        $input = $request->values;
        Guard::check($input['receipt_id'] === $before['receipt_id'] && $input['expected_source_version'] === $before['source_version'], 'CORRECTION_SOURCE_VERSION_CONFLICT');
        $accounts = Guard::indexed($posting['accounts'] ?? []);
        foreach ($accounts as $account) {
            Guard::check(($account['site_id'] ?? null) === $before['site_id'] && ($account['status'] ?? null) === 'READY'
                && Guard::uuid($account['customer_id'] ?? null), 'ACCOUNT_NOT_INITIALIZED');
            Guard::money($account['balance'] ?? null);
            Guard::version($account['version'] ?? null);
            Guard::check(Guard::money($account['sequence'] ?? null)->isLessThanOrEqualTo('18446744073709551615'), 'CORRECTION_ACCOUNT_SEQUENCE');
        }
        $selected = null;
        foreach ($before['segments'] as $segment) {
            if ($segment['id'] === $input['selected_segment_id']) {
                $selected = $segment;
            }
        }
        $wake = $before['money']['retained'] === '0' && $input['kind'] === 'AMOUNT';
        if ($wake) {
            Guard::check($input['selected_segment_id'] === null && is_array($before['zero_context']), 'CORRECTION_ZERO_CONTEXT_INVALID');
            $zero = $before['zero_context'];
            $selected = ['id' => $zero['ancestor_segment_id'], 'revision' => $zero['ancestor_revision'], 'origin_segment_id' => $zero['origin_segment_id'],
                'kind' => $zero['component_kind'], 'amount' => '0', 'customer_id' => $zero['customer_id'], 'account_id' => $zero['account_id'],
                'beneficiary_kind' => $zero['beneficiary_kind'], 'beneficiary_key' => $zero['beneficiary_key'], 'recipient_reference' => $zero['recipient_reference']];
        }
        $money = $before['money'];
        $groups = [];
        $accountEffects = [];
        $refund = null;
        if ($input['kind'] === 'CUSTOMER') {
            Guard::check($before['receipt_kind'] === 'DEBT_COLLECTION', 'CHECKOUT_CUSTOMER_CORRECTION_FORBIDDEN');
            Guard::check($selected !== null && $selected['kind'] === 'DEBT_COLLECTION', 'CORRECTION_SEGMENT_INVALID');
            $wrong = $this->account($accounts, $selected['account_id'], $selected['customer_id']);
            $correct = array_values(array_filter($accounts, fn (array $a): bool => $a['customer_id'] === $input['correct_customer_id']));
            Guard::check(count($correct) === 1, 'ACCOUNT_NOT_INITIALIZED');
            $correct = $correct[0];
            $math = $this->calculate(['kind' => 'CUSTOMER', 'amount' => $input['correction_amount'], 'available_amount' => $selected['amount'],
                'wrong_debt' => $wrong['balance'], 'correct_debt' => $correct['balance'], 'wrong_account_id' => $wrong['id'], 'correct_account_id' => $correct['id']]);
            foreach ($before['segments'] as $segment) {
                if ($segment['id'] !== $selected['id']) {
                    $groups[] = $this->child($segment, $segment['kind'], $segment['amount']);
                }
            }
            $this->append($groups, $selected, 'DEBT_COLLECTION', $math['remaining_attribution']);
            $changed = [...$selected, 'customer_id' => $correct['customer_id'], 'account_id' => $correct['id'],
                'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $correct['customer_id'], 'recipient_reference' => null];
            $this->append($groups, $changed, 'DEBT_COLLECTION', $math['valid_collection']);
            if ($math['refund_amount'] !== '0') {
                $refund = $this->refund($changed, $math['refund_amount']);
                $groups[] = $refund;
            }
            $money['debt_collection'] = (string) BigInteger::of($money['debt_collection'])->minus($input['correction_amount'])->plus($math['valid_collection']);
            $money['refund'] = (string) BigInteger::of($money['refund'])->plus($math['refund_amount']);
            $accountEffects = $math['account_effects'];
        } else {
            $tendered = Guard::money($input['amount_tendered']);
            $change = Guard::money($input['actual_historical_change']);
            Guard::check($change->isLessThanOrEqualTo($tendered), 'CORRECTION_FACT_INVALID');
            $newRetained = $tendered->minus($change);
            if ($before['receipt_kind'] === 'DEBT_COLLECTION') {
                Guard::check($selected !== null && $selected['kind'] === 'DEBT_COLLECTION', 'CORRECTION_SEGMENT_INVALID');
                $untouched = BigInteger::zero();
                foreach ($before['segments'] as $segment) {
                    if ($segment['id'] !== $selected['id']) {
                        $untouched = $untouched->plus($segment['amount']);
                        $groups[] = $this->child($segment, $segment['kind'], $segment['amount']);
                    }
                }
                Guard::check($newRetained->isGreaterThanOrEqualTo($untouched), 'CORRECTION_UNTOUCHED_AMOUNT_EXCEEDED');
                $selectedRetained = $newRetained->minus($untouched);
                $account = $this->account($accounts, $selected['account_id'], $selected['customer_id']);
                $math = $this->calculate(['kind' => 'STANDALONE_AMOUNT', 'debt' => $account['balance'], 'prior_debt_collection' => $selected['amount'],
                    'prior_retained' => $selected['amount'], 'amount_tendered' => (string) $selectedRetained, 'historical_change' => '0',
                    'existing_refund' => '0', 'account_id' => $account['id']]);
                $this->append($groups, $selected, 'DEBT_COLLECTION', $math['debt_collection_after']);
                if ($math['refund_amount'] !== '0') {
                    $refund = $this->refund($selected, $math['refund_amount']);
                    $groups[] = $refund;
                }
                $money['debt_collection'] = (string) BigInteger::of($money['debt_collection'])->minus($selected['amount'])->plus($math['debt_collection_after']);
                $money['refund'] = (string) BigInteger::of($money['refund'])->plus($math['refund_amount']);
            } else {
                Guard::check($input['selected_segment_id'] === null && $money['refund'] === '0', 'CORRECTION_REFUND_SOURCE_LOCKED');
                $retail = $before['sale_kind'] === 'RETAIL';
                $account = $retail ? null : $this->account($accounts, $before['original_account_id'], $before['original_customer_id']);
                $math = $this->calculate(['kind' => 'CHECKOUT_AMOUNT', 'sale_kind' => $before['sale_kind'], 'total' => $money['sale_total'],
                    'prior_paid' => $money['paid'], 'prior_credit' => $money['credit'], 'prior_debt_collection' => $money['debt_collection'],
                    'prior_retained' => $money['retained'], 'debt' => $account['balance'] ?? '0', 'amount_tendered' => $input['amount_tendered'],
                    'historical_change' => $input['actual_historical_change'], 'existing_refund' => $money['refund'], 'account_id' => $account['id'] ?? null]);
                $parent = $before['segments'][0] ?? $selected;
                Guard::check($parent !== null, 'CORRECTION_ZERO_CONTEXT_INVALID');
                foreach (['CURRENT_SALE' => $math['paid_after'], 'DEBT_COLLECTION' => $math['debt_collection_after']] as $kind => $amount) {
                    if ($amount === '0') {
                        continue;
                    }
                    $prior = array_values(array_filter($before['segments'], fn (array $s): bool => $s['kind'] === $kind))[0] ?? $parent;
                    if ($kind === 'DEBT_COLLECTION') {
                        Guard::check(! $retail && $account !== null, 'CORRECTION_RETAIL_DEBT_FORBIDDEN');
                        $prior['account_id'] = $account['id'];
                    } else {
                        $prior['account_id'] = null;
                    }
                    $this->append($groups, $prior, $kind, $amount);
                }
                if ($math['refund_amount'] !== '0') {
                    if ($parent['beneficiary_kind'] === 'ANONYMOUS') {
                        Guard::check($input['recipient_reference'] !== null, 'CORRECTION_REFUND_BENEFICIARY_REQUIRED');
                        $parent = [...$parent, 'beneficiary_kind' => 'REFERENCE', 'beneficiary_key' => $input['recipient_reference'],
                            'recipient_reference' => $input['recipient_reference']];
                    }
                    $refund = $this->refund($parent, $math['refund_amount']);
                    $groups[] = $refund;
                }
                $money = [...$money, 'current_sale' => $math['paid_after'], 'paid' => $math['paid_after'], 'credit' => $math['credit_after'],
                    'debt_collection' => $math['debt_collection_after'], 'refund' => $math['refund_amount']];
            }
            $accountEffects = $math['account_effects'];
            $money = [...$money, 'amount_tendered' => (string) $tendered, 'change' => (string) $change, 'retained' => (string) $newRetained];
        }
        $zeroContext = null;
        if ($money['retained'] === '0') {
            $ancestor = $selected ?? ($before['segments'][0] ?? null);
            Guard::check($ancestor !== null, 'CORRECTION_ZERO_CONTEXT_INVALID');
            foreach ($before['segments'] as $part) {
                Guard::check($part['kind'] !== 'REFUND_PAYABLE' && $part['beneficiary_kind'] === $ancestor['beneficiary_kind']
                    && $part['beneficiary_key'] === $ancestor['beneficiary_key'], 'CORRECTION_ZERO_CONTEXT_INVALID');
            }
            $zeroContext = ['ancestor_segment_id' => $ancestor['id'], 'ancestor_revision' => $ancestor['revision'], 'origin_segment_id' => $ancestor['origin_segment_id'],
                'component_kind' => $ancestor['kind'], 'customer_id' => $ancestor['customer_id'], 'account_id' => $ancestor['account_id'],
                'beneficiary_kind' => $ancestor['beneficiary_kind'], 'beneficiary_key' => $ancestor['beneficiary_key'], 'recipient_reference' => $ancestor['recipient_reference']];
        }
        $effects = [];
        foreach ($accountEffects as $effect) {
            $account = $accounts[$effect['account_id']];
            $effects[] = [...$effect, 'customer_id' => $account['customer_id'], 'version_before' => $account['version'],
                'version_after' => $account['version'] + 1, 'sequence_before' => $account['sequence'],
                'sequence_after' => (string) BigInteger::of($account['sequence'])->plus(1),
                'kind' => $input['kind'] === 'AMOUNT' ? 'AMOUNT_NET' : (BigInteger::of($effect['signed_amount'])->isPositive() ? 'CUSTOMER_RESTORE' : 'CUSTOMER_APPLY')];
            Guard::version($account['version'] + 1);
            Guard::check(BigInteger::of($account['sequence'])->plus(1)->isLessThanOrEqualTo('18446744073709551615'), 'CORRECTION_ACCOUNT_SEQUENCE');
        }

        return ['money' => $money, 'groups' => $groups, 'effects' => $effects, 'new_refund' => $refund, 'zero_context' => $zeroContext,
            'retained_delta' => (string) BigInteger::of($money['retained'])->minus($before['money']['retained']), 'wake' => $wake];
    }

    /**
     * @param  array<array-key,array<string,mixed>>  $accounts
     * @return array<string,mixed>
     */
    private function account(array $accounts, string $id, string $customerId): array
    {
        Guard::check(isset($accounts[$id]) && $accounts[$id]['customer_id'] === $customerId, 'ACCOUNT_NOT_INITIALIZED');

        return $accounts[$id];
    }

    /**
     * @param  array<string,mixed>  $parent
     * @return array<string,mixed>
     */
    private function child(array $parent, string $kind, string $amount): array
    {
        return ['parent_segment_id' => $parent['id'], 'parent_revision' => $parent['revision'], 'origin_segment_id' => $parent['origin_segment_id'],
            'kind' => $kind, 'amount' => $amount, 'customer_id' => $parent['customer_id'], 'account_id' => $kind === 'DEBT_COLLECTION' ? $parent['account_id'] : null,
            'beneficiary_kind' => $parent['beneficiary_kind'], 'beneficiary_key' => $parent['beneficiary_key'], 'recipient_reference' => $parent['recipient_reference'],
            'correction_refund_source_id' => $kind === 'REFUND_PAYABLE' && $parent['kind'] === 'REFUND_PAYABLE' ? $parent['correction_refund_source_id'] : null];
    }

    /**
     * @param  list<array<string,mixed>>  $groups
     * @param  array<string,mixed>  $parent
     */
    private function append(array &$groups, array $parent, string $kind, string $amount): void
    {
        if ($amount !== '0') {
            $groups[] = $this->child($parent, $kind, $amount);
        }
    }

    /**
     * @param  array<string,mixed>  $parent
     * @return array<string,mixed>
     */
    private function refund(array $parent, string $amount): array
    {
        return $this->child($parent, 'REFUND_PAYABLE', $amount);
    }

    /**
     * @param  array<string,mixed>  $facts
     * @return array<string,mixed>
     */
    private function calculate(array $facts): array
    {
        try {
            return $this->calculator->calculate(CorrectionData::from($facts))->toArray();
        } catch (CorrectionError $error) {
            throw new DomainError($error->errorCode, 'Bản sửa không thể áp dụng trên nguồn và số dư đang có.', $error->httpStatus,
                $error->field === null ? [] : ['field' => $error->field]);
        }
    }
}

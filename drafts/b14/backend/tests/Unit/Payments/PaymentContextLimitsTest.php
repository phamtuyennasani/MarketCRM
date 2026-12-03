<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use App\Models\CashSession;
use App\Models\CustomerSiteAccount;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Payments\Services\CalculateSettlement;
use App\Modules\Payments\Services\PaymentContext;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PaymentContextLimitsTest extends TestCase
{
    #[DataProvider('exhaustedCounters')]
    public function test_actual_ledger_increment_is_rejected_before_business_writes(string $target, string $sequence, int $version): void
    {
        $context = $target === 'account'
            ? $this->context(accountSequence: $sequence, accountVersion: $version)
            : $this->context(cashSequence: $sequence, cashVersion: $version);
        $plan = $target === 'account'
            ? (new CalculateSettlement)->checkout('WHOLESALE', '1000', '400', '0')
            : (new CalculateSettlement)->checkout('WHOLESALE', '1000', '400', '400');
        try {
            $context->assertLimits($plan);
            $this->fail('Exhausted counter must not wrap.');
        } catch (DomainError $error) {
            $this->assertSame('PAYMENT_LIMIT_EXCEEDED', $error->errorCode);
            $this->assertSame(422, $error->httpStatus);
            $this->assertSame(['field' => $target === 'account' ? 'account' : 'cash_session'], $error->details);
        }
    }

    /** @return array<string,array{string,string,int}> */
    public static function exhaustedCounters(): array
    {
        return [
            'account sequence' => ['account', '18446744073709551615', 2],
            'account version' => ['account', '1', 4294967295],
            'cash sequence' => ['cash', '18446744073709551615', 2],
            'cash version' => ['cash', '1', 4294967295],
        ];
    }

    public function test_fully_paid_new_sale_does_not_need_an_account_counter_increment(): void
    {
        $context = $this->context(accountSequence: '18446744073709551615', accountVersion: 4294967295);
        $plan = (new CalculateSettlement)->checkout('WHOLESALE', '1000', '400', '400');
        $context->assertLimits($plan);
        $this->assertSame('1000', $plan->debtAfter);
        $this->assertSame('0', $plan->debtAddedAtCheckout);
        $this->assertSame('0', $plan->debtCollectionAmount);
    }

    public function test_zero_collection_does_not_need_any_counter_increment(): void
    {
        $context = $this->context(accountSequence: '18446744073709551615', accountVersion: 4294967295,
            cashSequence: '18446744073709551615', cashVersion: 4294967295);
        $plan = (new CalculateSettlement)->collection('1000', '0');
        $context->assertLimits($plan);
        $this->assertNull($plan->receiptKind());
    }

    public function test_cash_overflow_does_not_expose_the_aggregate_cash_balance(): void
    {
        $context = $this->context(cashBalance: '99999999999999999999');
        try {
            $context->assertLimits((new CalculateSettlement)->checkout('WHOLESALE', '1000', '1', '1'));
            $this->fail('Cash overflow must be rejected.');
        } catch (DomainError $error) {
            $this->assertSame(422, $error->httpStatus);
            $this->assertSame(['field' => 'amount_tendered'], $error->details);
            $this->assertStringNotContainsString('99999999999999999999', $error->getMessage());
        }
    }

    public function test_public_preview_keeps_account_facts_and_excludes_cash_aggregate(): void
    {
        $context = $this->context(cashBalance: '9300000');
        $plan = (new CalculateSettlement)->checkout('WHOLESALE', '1000', '400', '0');
        $public = $context->preview($plan);
        $this->assertSame('1000', $public['debt_before']);
        $this->assertSame('1400', $public['debt_after']);
        $this->assertSame('ACCOUNT', $public['account_id']);
        $this->assertSame(2, $public['account_version']);
        $this->assertSame(2, $public['cash_session_version']);
        $this->assertArrayNotHasKey('posted_balance', $public);
        $this->assertArrayNotHasKey('cash_before', $public);
        $this->assertArrayNotHasKey('cash_after', $public);
        $this->assertStringNotContainsString('9300000', json_encode($public, JSON_THROW_ON_ERROR));
        $this->assertSame('OPEN', $context->identityFacts()['shift_status']);
        $this->assertSame(2, $context->identityFacts()['shift_version']);
        $this->assertSame('OPEN', $context->identityFacts()['cash_session_state']);
    }

    public function test_immutable_before_versions_are_captured_when_context_is_created(): void
    {
        $context = $this->context();
        $account = $context->account;
        $this->assertNotNull($account);
        $account->setRawAttributes(['id' => 'ACCOUNT', 'balance' => '500', 'version' => 3, 'last_sequence' => '2']);
        $context->session->setRawAttributes(['id' => 'SESSION', 'posted_balance' => '1200', 'version' => 3, 'last_sequence' => '2']);
        $this->assertSame('1000', $context->debtBefore);
        $this->assertSame(2, $context->accountVersionBefore);
        $this->assertSame('5000', $context->cashBalanceBefore);
        $this->assertSame(2, $context->cashSessionVersionBefore);
    }

    private function context(string $accountSequence = '1', int $accountVersion = 2, string $cashSequence = '1',
        int $cashVersion = 2, string $cashBalance = '5000'): PaymentContext
    {
        $site = (new Site)->setRawAttributes(['id' => 'SITE']);
        $shift = (new Shift)->setRawAttributes(['id' => 'SHIFT', 'business_period_id' => 'PERIOD', 'operating_mode' => 'STOCK_AND_CASH',
            'status' => 'OPEN', 'version' => 2]);
        $session = (new CashSession)->setRawAttributes(['id' => 'SESSION', 'state' => 'OPEN', 'posted_balance' => $cashBalance,
            'version' => $cashVersion, 'last_sequence' => $cashSequence]);
        $account = (new CustomerSiteAccount)->setRawAttributes(['id' => 'ACCOUNT', 'balance' => '1000', 'version' => $accountVersion,
            'last_sequence' => $accountSequence]);

        return new PaymentContext($site, $shift, $session, null, $account, 'EPOCH');
    }
}

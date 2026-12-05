<?php

declare(strict_types=1);

namespace Tests\Unit\SaleReturns;

use App\Models\ReturnFinancialResolution;
use App\Modules\Payments\Refunds\Services\SaleReturnFinancialService;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Yaml\Parser;

final class DebtFirstOpenApiContractTest extends TestCase
{
    #[DataProvider('splits')]
    public function test_real_preview_payload_matches_documented_names_required_fields_and_beneficiary_enum(?string $customerId, ?array $account): void
    {
        $class = new ReflectionClass(PreviewSaleReturn::class);
        $payload = $class->getMethod('debtFirstPreview')->invoke($class->newInstanceWithoutConstructor(), $customerId, 'SALE-001', '200000', $account, null);
        $this->assertDocumentedObject('DebtFirstSettlementPreview', $payload);
        $this->assertSame('DEBT_FIRST', $payload['settlement_policy']);
        $schema = $this->schemas()['DebtFirstSettlementPreview'];
        $this->assertContains($payload['beneficiary_kind'], $schema['properties']['beneficiary_kind']['enum']);
        $this->assertArrayNotHasKey('policy', $payload);
    }

    public static function splits(): array
    {
        $customer = '10000000-0000-4000-8000-000000000001';
        $account = ['id' => '10000000-0000-4000-8000-000000000002', 'version' => 1];

        return [
            'debt only' => [$customer, [...$account, 'balance' => '300000']],
            'debt and cash' => [$customer, [...$account, 'balance' => '150000']],
            'cash only' => [$customer, [...$account, 'balance' => '0']],
            'walk in' => [null, null],
        ];
    }

    public function test_request_and_result_contracts_include_the_fields_used_by_debt_first_commands(): void
    {
        $schemas = $this->schemas();
        foreach (['SaleReturnPreviewInput', 'SaleReturnPostInput'] as $name) {
            $this->assertArrayHasKey('expected_account_version', $schemas[$name]['properties']);
            $this->assertArrayHasKey('recipient_reference', $schemas[$name]['properties']);
        }
        $resolution = new ReturnFinancialResolution;
        $resolution->setRawAttributes([
            'status' => 'APPROVED_PENDING_PAYOUT', 'return_value' => '200000', 'account_balance_before' => '150000',
            'debt_cancel_amount' => '150000', 'refund_amount' => '50000', 'account_balance_after' => '0',
            'debt_entry_id' => '10000000-0000-4000-8000-000000000003',
            'refund_obligation_id' => '10000000-0000-4000-8000-000000000004', 'beneficiary_kind' => 'CUSTOMER', 'recipient_reference' => null,
        ]);
        $this->assertDocumentedObject('DebtFirstSettlementResult', SaleReturnFinancialService::settlementPayload($resolution));
        $this->assertSame('#/components/schemas/DebtFirstSettlementResult', $schemas['SaleReturnResult']['properties']['settlement']['$ref']);
        foreach (['SaleReturnSummary', 'SaleReturn', 'SaleReturnResult'] as $name) {
            $this->assertSame('#/components/schemas/ReturnEffectiveFinancialStatus', $schemas[$name]['properties']['effective_financial_status']['$ref']);
        }
    }

    private function schemas(): array
    {
        return (new Parser(maxAliasesForCollections: 4096))->parseFile(dirname(__DIR__, 4).'/docs/openapi.yaml')['components']['schemas'];
    }

    private function assertDocumentedObject(string $name, array $payload): void
    {
        $schema = $this->schemas()[$name];
        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame([], array_values(array_diff($schema['required'], array_keys($payload))), $name.' missing required fields');
        $this->assertSame([], array_values(array_diff(array_keys($payload), array_keys($schema['properties']))), $name.' undocumented fields');
    }
}

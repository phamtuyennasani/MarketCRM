<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\Customer;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Actions\ApproveSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\CreateSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\PreviewCorrectionApproval;
use App\Modules\Payments\Corrections\Actions\PreviewSettlementCorrection;
use App\Modules\Payments\Corrections\Actions\RejectSettlementCorrection;
use App\Modules\Sales\Actions\PostSale;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TestSandboxLease;

final class ReviewRegressionTest extends CorrectionsCommandTestCase
{
    public static function historicalResults(): iterable
    {
        yield 'historical create stays pending after approval' => ['CREATE', 'POSTED'];
        yield 'approval must remain posted' => ['APPROVE', 'REJECTED'];
        yield 'rejection must remain rejected' => ['REJECT', 'POSTED'];
    }

    /** Privileged persisted corruption, not a client-writable HTTP field. */
    #[DataProvider('historicalResults')]
    public function test_historical_claim_result_must_agree_with_its_original_workflow_operation(string $operation, string $corruptStatus): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        if ($operation === 'REJECT') {
            app(RejectSettlementCorrection::class)->handle($this->actor, 'review-proof-reject', [
                'schema' => 1, 'correction_id' => $source->id, 'expected_version' => 1, 'reason' => 'Chưa đủ căn cứ đối chiếu.',
            ]);
        } else {
            $this->approveCorrection($source);
        }
        $source->refresh();
        $this->assertLedgersReconcile();
        $field = match ($operation) {
            'CREATE' => 'create_request_result_id', 'APPROVE' => 'approve_request_result_id', 'REJECT' => 'reject_request_result_id',
        };
        $claim = RequestResult::query()->whereKey($source->getAttribute($field))->firstOrFail();
        $payload = $claim->result_payload;
        $this->assertNotSame($corruptStatus, $payload['status']);
        $payload['status'] = $corruptStatus;
        DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        $before = $this->rowDigests();
        try {
            $this->effectiveReceipt($receipt);
            $this->fail('A correct document_id alone cannot prove a corrupted historical command result.');
        } catch (DomainError $error) {
            $this->assertSame('CORRECTION_COMMAND_PROOF', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests(), 'An integrity reader must reject rather than repair history.');
    }

    public static function namedRetailPreviews(): iterable
    {
        yield 'request preview' => ['REQUEST'];
        yield 'approval preview' => ['APPROVAL'];
    }

    #[DataProvider('namedRetailPreviews')]
    public function test_named_retail_preview_requires_customer_read_scope_or_redacts_every_customer_reference(string $purpose): void
    {
        $this->prepareCheckout();
        $customer = Customer::factory()->create(['type' => 'RETAIL']);
        $sale = app(PostSale::class)->handle($this->actor, 'review-named-retail', $this->confirmCheckout([
            ...$this->checkoutInput('400000', 'RETAIL'), 'customer_id' => $customer->id,
        ]));
        $receipt = PaymentReceipt::query()->whereKey($sale['receipt_id'])->firstOrFail();
        $input = $this->correctionAmountInput($receipt, '500000');
        if ($purpose === 'APPROVAL') {
            $source = $this->createCorrection($input);
            $input = $this->approvalInput($source);
        }
        $limited = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', ['payments.view', 'payments.correct', 'sales.view', 'refund.approve'])->pluck('id'));
        $limited->roles()->attach($role);
        $limited->sites()->attach($this->site);
        $this->assertFalse(app(Access::class)->allows($limited, 'customers.view', $this->site->id));
        $before = $this->rowDigests();
        try {
            $preview = $purpose === 'REQUEST'
                ? app(PreviewSettlementCorrection::class)->handle($limited, $input)
                : app(PreviewCorrectionApproval::class)->handle($limited, $input);
        } catch (AuthorizationException) {
            $this->assertSame($before, $this->rowDigests());

            return;
        }
        $this->assertSame($before, $this->rowDigests(), 'A preview must remain read-only.');
        $this->assertStringNotContainsString($customer->id, json_encode($preview, JSON_THROW_ON_ERROR),
            'No nested preview property may disclose the named retail customer identity.');
        $this->assertCustomerReferencesRedacted($preview);
    }

    public static function revocableCommands(): iterable
    {
        yield 'create' => ['CREATE'];
        yield 'approve' => ['APPROVE'];
        yield 'reject' => ['REJECT'];
    }

    /** Real primary isolation; never force an unsupported RR writer configuration. */
    #[DataProvider('revocableCommands')]
    public function test_current_scope_revoked_after_initial_acl_read_prevents_every_workflow_write(string $operation): void
    {
        $this->assertSame('READ-COMMITTED', DB::selectOne('SELECT @@transaction_isolation AS value')->value);
        $receipt = $this->prepareCorrectionReceipt();
        $request = $this->correctionAmountInput($receipt);
        if ($operation === 'CREATE') {
            $action = app(CreateSettlementCorrection::class);
            $input = $this->confirmCorrection($request);
        } else {
            $source = $this->createCorrection($request);
            if ($operation === 'APPROVE') {
                $action = app(ApproveSettlementCorrection::class);
                $input = $this->confirmCorrectionApproval($source);
            } else {
                $action = app(RejectSettlementCorrection::class);
                $input = ['schema' => 1, 'correction_id' => $source->id, 'expected_version' => 1,
                    'reason' => 'Đối chiếu chưa đủ căn cứ duyệt yêu cầu.'];
            }
        }
        config(['database.connections.review_acl' => config('database.connections.mysql')]);
        $external = DB::connection('review_acl');
        app(TestDatabaseGuard::class)->assertSafe('review_acl');
        TestSandboxLease::verifyOwned($external);
        $this->assertNotSame((int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id,
            (int) $external->selectOne('SELECT CONNECTION_ID() AS id')->id);
        $this->assertSame('READ-COMMITTED', $external->selectOne('SELECT @@transaction_isolation AS value')->value);
        $tables = array_values(array_diff(array_keys($this->rowDigests()), ['user_sites']));
        $before = $this->rowDigests($tables);
        $armed = true;
        $revocations = 0;
        DB::listen(function (QueryExecuted $query) use ($external, &$armed, &$revocations): void {
            if ($armed && $query->connectionName === 'mysql' && preg_match('/^select .* from `sites` .*for update$/i', $query->sql)) {
                $armed = false;
                // A separate committed transaction can revoke the pivot without changing the Site row.
                $revocations += $external->table('user_sites')->where('user_id', $this->actor->id)->where('site_id', $this->site->id)->delete();
            }
        });
        try {
            $action->handle($this->actor, 'review-revoked-command', $input);
            $this->fail('Revoked current site scope must stop the command after its Site lock.');
        } catch (AuthorizationException) {
            $this->assertSame(1, $revocations, 'The external revocation must actually commit before the later ACL check.');
        } finally {
            $armed = false;
            DB::disconnect('review_acl');
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame($before, $this->rowDigests($tables), 'Only the separate ACL revocation may persist.');
        $this->assertSame(0, RequestResult::query()->where('request_key', 'review-revoked-command')->count());
        $this->assertFalse($this->actor->sites()->whereKey($this->site->id)->exists());
    }

    /** @param array<array-key,mixed> $value */
    private function assertCustomerReferencesRedacted(array $value): void
    {
        if (($value['beneficiary_kind'] ?? null) === 'CUSTOMER') {
            $this->assertArrayNotHasKey('beneficiary_key', $value, 'A CUSTOMER beneficiary key is the customer identity.');
        }
        foreach ($value as $key => $part) {
            $this->assertNotContains($key, ['customer_id', 'account_id'],
                'payments.correct does not grant customers.view for a named retail customer.');
            if (is_array($part)) {
                $this->assertCustomerReferencesRedacted($part);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Corrections;

use App\Modules\Payments\Corrections\Data\CorrectionApprovalData;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\CurrentCorrectionClaim;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewToken;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use DateTimeImmutable;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/GraphFixture.php';

final class CorrectionDomainTest extends TestCase
{
    public function test_virtual_source_is_read_only_and_materialization_preserves_the_exact_fingerprint(): void
    {
        $f = new GraphFixture;
        $virtual = $f->proof->read($f->graph());
        self::assertFalse($virtual->persistedRoot);
        self::assertNull($f->rows['root']);
        self::assertSame([], $f->rows['segments']);
        self::assertSame(GraphFixture::id(1), $virtual->body['root_id']);
        self::assertSame(GraphFixture::id(12), $virtual->body['segments'][0]['id']);
        $f->materialize();
        $persisted = $f->proof->read($f->graph());
        self::assertTrue($persisted->persistedRoot);
        self::assertSame($virtual->manifest(), $persisted->manifest());
    }

    #[DataProvider('unpostedStates')]
    public function test_pending_and_rejected_requests_do_not_change_financial_state(bool $rejected): void
    {
        $f = new GraphFixture;
        $before = $f->proof->read($f->graph());
        $f->pending($rejected);
        self::assertSame($before->manifest(), $f->proof->read($f->graph())->manifest());
        self::assertSame([], $f->rows['effects']);
        self::assertSame([], $f->rows['entries']);
    }

    public static function unpostedStates(): iterable
    {
        yield 'pending' => [false];
        yield 'rejected' => [true];
    }

    public function test_standalone_amount_proves_typed_entry_cash_projection_and_current_tip(): void
    {
        $f = new GraphFixture;
        $id = $f->post($f->request());
        $state = $f->proof->read($f->graph());
        self::assertSame(2, $state->body['source_version']);
        self::assertSame($id, $state->body['latest_correction_id']);
        self::assertSame('80', $state->body['money']['retained']);
        self::assertSame('920', $f->rows['accounts'][0]['balance']);
        self::assertSame('20', $f->rows['entries'][0]['signed_amount']);
        self::assertSame('980', $f->rows['corrections'][0]['projection_after']);
        self::assertSame('1', $f->rows['corrections'][0]['posting_manifest']['cash']['sequence']);
    }

    public function test_partial_customer_then_amount_preserves_other_customer_and_existing_refund(): void
    {
        $f = new GraphFixture;
        $f->rows['accounts'][1]['balance'] = '20';
        $f->post($f->request('CUSTOMER'));
        $first = $f->proof->read($f->graph());
        self::assertSame(['60', '20', '20'], array_column($first->body['segments'], 'amount'));
        self::assertSame('80', $first->body['money']['debt_collection']);
        self::assertSame('20', $first->body['money']['refund']);
        $selected = $first->body['segments'][0]['id'];
        $refundId = $first->body['refunds'][0]['id'];
        $f->post($f->request('AMOUNT', ['selected_segment_id' => $selected, 'amount_tendered' => '90']));
        $after = $f->proof->read($f->graph());
        self::assertSame(['20', '20', '50'], array_column($after->body['segments'], 'amount'));
        self::assertSame('0', $f->rows['accounts'][1]['balance']);
        self::assertSame('950', $f->rows['accounts'][0]['balance']);
        self::assertSame('70', $after->body['money']['debt_collection']);
        self::assertSame('20', $after->body['money']['refund']);
        self::assertCount(1, $after->body['refunds']);
        self::assertCount(1, $after->body['obligations']);
        self::assertSame($refundId, $after->body['segments'][1]['correction_refund_source_id']);
    }

    public function test_header_amount_cannot_consume_an_untouched_attribution(): void
    {
        $f = new GraphFixture;
        $f->post($f->request('CUSTOMER'));
        $state = $f->proof->read($f->graph());
        $request = $f->request('AMOUNT', ['selected_segment_id' => $state->body['segments'][0]['id'], 'amount_tendered' => '39']);
        $this->error('CORRECTION_UNTOUCHED_AMOUNT_EXCEEDED', fn () => $f->plans->prepare($state, $request, $f->posting($request)));
    }

    public function test_whole_zero_repeat_zero_and_positive_restart_keep_verified_historical_beneficiary(): void
    {
        $f = new GraphFixture;
        $f->post($f->request('AMOUNT', ['amount_tendered' => '0']));
        $zero = $f->proof->read($f->graph());
        self::assertSame([], $zero->body['segments']);
        self::assertSame(GraphFixture::id(12), $zero->body['zero_context']['ancestor_segment_id']);
        self::assertSame('1000', $f->rows['accounts'][0]['balance']);
        $f->post($f->request('AMOUNT', ['amount_tendered' => '0']));
        $again = $f->proof->read($f->graph());
        self::assertSame($zero->body['zero_context'], $again->body['zero_context']);
        $f->post($f->request('AMOUNT', ['amount_tendered' => '80']));
        $after = $f->proof->read($f->graph());
        self::assertSame(4, $after->body['source_version']);
        self::assertSame('80', $after->body['segments'][0]['amount']);
        self::assertSame(GraphFixture::id(12), $after->body['segments'][0]['parent_segment_id']);
        self::assertSame(1, $after->body['segments'][0]['parent_revision']);
        self::assertSame(GraphFixture::id(4), $after->body['segments'][0]['customer_id']);
        self::assertSame('920', $f->rows['accounts'][0]['balance']);
    }

    public function test_checkout_two_component_zero_can_restart_without_zero_segments(): void
    {
        $f = new GraphFixture('CHECKOUT');
        $f->post($f->request('AMOUNT', ['amount_tendered' => '0']));
        self::assertSame([], $f->proof->read($f->graph())->body['segments']);
        $f->post($f->request('AMOUNT', ['amount_tendered' => '80']));
        $after = $f->proof->read($f->graph());
        self::assertSame(['70', '10'], array_column($after->body['segments'], 'amount'));
        self::assertSame('920', $f->rows['accounts'][0]['balance']);
    }

    public function test_anonymous_retail_amount_uses_no_debt_account_and_requires_a_refund_recipient(): void
    {
        $f = new GraphFixture('CHECKOUT');
        $f->rows['original'] = [...$f->rows['original'], 'sale_kind' => 'RETAIL', 'customer_id' => null, 'account_id' => null];
        $f->rows['original']['plan'] = [...$f->rows['original']['plan'], 'sale_kind' => 'RETAIL', 'amount_tendered' => '70',
            'paid_at_checkout' => '70', 'debt_collection_amount' => '0', 'retained_amount' => '70', 'debt_before' => '0', 'debt_after' => '0'];
        $f->rows['original']['components'] = [['id' => GraphFixture::id(11), 'kind' => 'CURRENT_SALE', 'amount' => '70']];
        $f->rows['accounts'] = [];
        $request = $f->request('AMOUNT', ['amount_tendered' => '80']);
        $this->error('CORRECTION_REFUND_BENEFICIARY_REQUIRED', fn () => $f->plans->prepare($f->proof->read($f->graph()), $request, $f->posting($request)));
        $f->post($f->request('AMOUNT', ['amount_tendered' => '80', 'recipient_reference' => 'Biên nhận khách lẻ R-01']));
        $state = $f->proof->read($f->graph());
        self::assertSame(['70', '10'], array_column($state->body['segments'], 'amount'));
        self::assertSame([], $f->rows['effects']);
        self::assertSame([], $f->rows['entries']);
        self::assertSame('REFERENCE', $state->body['refunds'][0]['beneficiary_kind']);
        self::assertSame('Biên nhận khách lẻ R-01', $state->body['obligations'][0]['recipient_reference']);
    }

    public function test_original_closed_cash_has_no_projection_in_current_cash_and_approval_can_use_new_shift(): void
    {
        $f = new GraphFixture;
        $request = $f->request(); // Original request was made in old shift.
        $f->closeOriginalCash();
        $f->post($request);
        $f->proof->read($f->graph());
        $source = $f->rows['corrections'][0];
        self::assertSame(GraphFixture::id(6), $source['expected_shift_id']);
        self::assertSame(GraphFixture::id(60), $source['posting_shift_id']);
        self::assertFalse($source['cash_projection_applied']);
        self::assertNull($source['projection_after']);
        self::assertSame('-20', $source['cash_delta']);
    }

    #[DataProvider('corruptions')]
    public function test_graph_corruption_is_rejected(string $table, int $index, string $field, mixed $value, string $error): void
    {
        $f = new GraphFixture;
        $f->post($f->request());
        if ($table === 'root') {
            $f->rows[$table][$field] = $value;
        } else {
            $f->rows[$table][$index][$field] = $value;
        }
        $this->error($error, fn () => $f->proof->read($f->graph()));
    }

    public static function corruptions(): iterable
    {
        yield 'root tip' => ['root', 0, 'manifest_fingerprint', str_repeat('b', 64), 'CORRECTION_ROOT_TIP'];
        yield 'root scope' => ['root', 0, 'site_id', GraphFixture::id(99), 'CORRECTION_ROOT_SCOPE'];
        yield 'chain source version' => ['corrections', 0, 'source_version', 2, 'CORRECTION_CHAIN_CONTINUITY'];
        yield 'before manifest' => ['corrections', 0, 'before_fingerprint', str_repeat('b', 64), 'CORRECTION_BEFORE_MANIFEST'];
        yield 'amount totals' => ['corrections', 0, 'retained_after', '81', 'CORRECTION_AMOUNT_PROOF'];
        yield 'workflow version' => ['corrections', 0, 'version', 3, 'CORRECTION_WORKFLOW_VERSION'];
        yield 'signed delta' => ['corrections', 0, 'retained_delta', '-19', 'CORRECTION_DELTA_PROOF'];
        yield 'claim actor' => ['requests', 1, 'actor_user_id', GraphFixture::id(99), 'CORRECTION_COMMAND_PROOF'];
        yield 'claim operation' => ['requests', 1, 'operation', CorrectionSourceProof::CREATE, 'CORRECTION_COMMAND_PROOF'];
        yield 'claim pending' => ['requests', 1, 'posted_at', null, 'CORRECTION_COMMAND_PROOF'];
        yield 'marker typed status' => ['postings', 0, 'correction_status', 'PENDING_APPROVAL', 'CORRECTION_POSTED_STATE'];
        yield 'marker scope' => ['postings', 0, 'site_id', GraphFixture::id(99), 'CORRECTION_POSTING_SCOPE'];
        yield 'segment parent' => ['segments', 1, 'parent_segment_id', GraphFixture::id(99), 'CORRECTION_SEGMENT_PLAN'];
        yield 'segment beneficiary' => ['segments', 1, 'beneficiary_key', GraphFixture::id(99), 'CORRECTION_SEGMENT_PLAN'];
        yield 'segment staging committed' => ['segments', 1, 'status', 'POSTING', 'CORRECTION_SEGMENT_SCOPE'];
        yield 'account effect amount' => ['effects', 0, 'signed_amount', '19', 'CORRECTION_EFFECT_PLAN'];
        yield 'entry typed id' => ['entries', 0, 'settlement_correction_effect_id', GraphFixture::id(99), 'CORRECTION_ENTRY_SOURCE'];
        yield 'entry sequence' => ['entries', 0, 'sequence', '3', 'CORRECTION_ENTRY_SOURCE'];
        yield 'entry forbidden branch' => ['entries', 0, 'payment_receipt_id', GraphFixture::id(1), 'CORRECTION_ENTRY_BRANCH'];
        yield 'cash projection' => ['corrections', 0, 'projection_after', '979', 'CORRECTION_CASH_PROJECTION'];
    }

    public function test_existing_refund_obligation_and_historical_source_are_fingerprinted_and_proven(): void
    {
        $f = new GraphFixture;
        $f->rows['accounts'][1]['balance'] = '20';
        $f->post($f->request('CUSTOMER'));
        $f->rows['obligations'][0]['paid_amount'] = '1';
        $this->error('CORRECTION_OBLIGATION_STATE', fn () => $f->proof->read($f->graph()));
    }

    public function test_stale_pending_request_keeps_its_verified_historical_before_manifest(): void
    {
        $f = new GraphFixture;
        $f->pending();
        $f->post($f->request());
        $state = $f->proof->read($f->graph());
        self::assertSame(2, $state->body['source_version']);
        self::assertSame(1, $f->rows['corrections'][0]['source_version']);
        self::assertSame('100', $f->rows['corrections'][0]['before_manifest']['money']['retained']);
    }

    public function test_older_parent_cannot_be_selected_when_the_immediate_revision_is_positive(): void
    {
        $f = new GraphFixture;
        $f->post($f->request());
        $f->post($f->request('AMOUNT', ['amount_tendered' => '70']));
        $f->rows['segments'][2]['parent_segment_id'] = GraphFixture::id(12);
        $f->rows['segments'][2]['parent_revision'] = 1;
        $this->error('CORRECTION_SEGMENT_PLAN', fn () => $f->proof->read($f->graph()));
    }

    public function test_unposted_source_cannot_carry_financial_children_or_projection(): void
    {
        $f = new GraphFixture;
        $f->pending();
        $f->rows['corrections'][0]['retained_after'] = '1';
        $this->error('CORRECTION_UNPOSTED_MONEY', fn () => $f->proof->read($f->graph()));
    }

    public function test_missing_marker_and_orphan_typed_entry_are_not_silently_ignored(): void
    {
        $f = new GraphFixture;
        $f->post($f->request());
        $saved = $f->rows['postings'];
        $f->rows['postings'] = [];
        $this->error('CORRECTION_POSTING_MARKER', fn () => $f->proof->read($f->graph()));
        $f->rows['postings'] = $saved;
        $f->rows['entries'][] = [...$f->rows['entries'][0], 'id' => GraphFixture::id(999), 'settlement_correction_id' => GraphFixture::id(998), 'source_id' => GraphFixture::id(998)];
        $this->error('CORRECTION_ORPHAN_ENTRY', fn () => $f->proof->read($f->graph()));
    }

    public function test_refund_source_requires_its_exact_original_segment_even_after_copying(): void
    {
        $f = new GraphFixture;
        $f->rows['accounts'][1]['balance'] = '20';
        $f->post($f->request('CUSTOMER'));
        $f->rows['refundSources'][0]['segment_id'] = GraphFixture::id(12);
        $this->error('CORRECTION_REFUND_ORIGIN', fn () => $f->proof->read($f->graph()));
    }

    public function test_balance_conflict_is_rejected_without_restoring_invoice_allocation(): void
    {
        $f = new GraphFixture('CHECKOUT');
        $f->rows['original']['plan'] = [...$f->rows['original']['plan'], 'amount_tendered' => '40', 'paid_at_checkout' => '40',
            'debt_added_at_checkout' => '30', 'debt_collection_amount' => '0', 'retained_amount' => '40'];
        $f->rows['original']['components'] = [['id' => GraphFixture::id(11), 'kind' => 'CURRENT_SALE', 'amount' => '40']];
        $f->rows['accounts'][0]['balance'] = '0'; // Later independent collection has already consumed that credit.
        $request = $f->request('AMOUNT', ['amount_tendered' => '70']);
        $this->error('CORRECTION_DEBT_CONFLICT', fn () => $f->plans->prepare($f->proof->read($f->graph()), $request, $f->posting($request)));
        self::assertSame([], $f->rows['entries']);
    }

    #[DataProvider('invalidAmounts')]
    public function test_public_money_facts_reject_noncanonical_values_with_422(mixed $amount): void
    {
        $f = new GraphFixture;
        try {
            $f->request('AMOUNT', ['amount_tendered' => $amount]);
            self::fail('Expected strict money input rejection.');
        } catch (DomainError $error) {
            self::assertSame('CORRECTION_INPUT_INVALID', $error->errorCode);
            self::assertSame(422, $error->httpStatus);
        }
    }

    public static function invalidAmounts(): iterable
    {
        foreach ([1, 1.0, '-1', '01', '1.0', '1e3', '100000000000000000000', null] as $index => $amount) {
            yield (string) $index => [$amount];
        }
    }

    #[DataProvider('currentOperations')]
    public function test_only_the_exact_current_pending_claim_is_allowed_in_writer_finalization(string $operation): void
    {
        $f = new GraphFixture;
        match ($operation) {
            CorrectionSourceProof::CREATE => $f->pending(),
            CorrectionSourceProof::REJECT => $f->pending(true),
            default => $f->post($f->request()),
        };
        $index = $operation === CorrectionSourceProof::CREATE ? 0 : 1;
        $claim = &$f->rows['requests'][$index];
        $claim = [...$claim, 'request_key' => 'current-pending', 'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
        $current = CurrentCorrectionClaim::fromRow($claim, new CommandContext($claim['actor_user_id'], $operation, 'current-pending', $claim['site_id']));
        unset($claim);
        $f->proof->assertPosting($f->graph(), $current);
        self::assertNotNull($f->rows['root']);
        $this->error('CORRECTION_COMMAND_PROOF', fn () => $f->proof->read($f->graph()));
    }

    public static function currentOperations(): iterable
    {
        yield 'create' => [CorrectionSourceProof::CREATE];
        yield 'approve' => [CorrectionSourceProof::APPROVE];
        yield 'reject' => [CorrectionSourceProof::REJECT];
    }

    public function test_current_claim_cannot_excuse_an_older_pending_claim(): void
    {
        $f = new GraphFixture;
        $f->post($f->request());
        $f->post($f->request('AMOUNT', ['amount_tendered' => '70']));
        $f->rows['requests'][1]['posted_at'] = null;
        $claim = &$f->rows['requests'][3];
        $claim = [...$claim, 'request_key' => 'current-pending', 'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
        $current = CurrentCorrectionClaim::fromRow($claim, new CommandContext($claim['actor_user_id'], CorrectionSourceProof::APPROVE, 'current-pending', $claim['site_id']));
        unset($claim);
        $this->error('CORRECTION_COMMAND_PROOF', fn () => $f->proof->assertPosting($f->graph(), $current));
    }

    #[DataProvider('historicalPayloadChanges')]
    public function test_committed_claim_requires_the_complete_historical_result_dto(int $claimIndex, string $field, mixed $value): void
    {
        $f = new GraphFixture;
        $f->post($f->request());
        $f->rows['requests'][$claimIndex]['result_payload'][$field] = $value;
        $this->error('CORRECTION_COMMAND_PROOF', fn () => $f->proof->read($f->graph()));
    }

    public static function historicalPayloadChanges(): iterable
    {
        foreach ([0 => 'create', 1 => 'approve'] as $index => $operation) {
            foreach (['status' => 'REJECTED', 'version' => 99, 'receipt_id' => GraphFixture::id(99), 'source_version' => 99,
                'requested_at' => '2026-12-03T00:00:01.000000Z', 'decision_at' => '2026-12-03T00:02:00.000000Z',
                'posted_balance' => '123456'] as $field => $value) {
                yield $operation.' '.$field => [$index, $field, $value];
            }
        }
    }

    public function test_rejected_claim_cannot_report_an_approval_or_leak_an_extra_aggregate(): void
    {
        $f = new GraphFixture;
        $f->pending(true);
        $f->rows['requests'][1]['result_payload']['status'] = 'POSTED';
        $this->error('CORRECTION_COMMAND_PROOF', fn () => $f->proof->read($f->graph()));
    }

    #[DataProvider('claimScopes')]
    public function test_current_claim_must_match_server_operation_key_actor_and_site(string $field, string $value): void
    {
        $row = ['id' => GraphFixture::id(90), 'operation' => CorrectionSourceProof::APPROVE, 'request_key' => 'current', 'actor_user_id' => GraphFixture::id(20),
            'site_id' => GraphFixture::id(2), 'payload_hash' => str_repeat('a', 64), 'posted_at' => null, 'result_reference' => null, 'result_payload' => null];
        $row[$field] = $value;
        $this->error('CORRECTION_CURRENT_CLAIM', fn () => CurrentCorrectionClaim::fromRow($row,
            new CommandContext(GraphFixture::id(20), CorrectionSourceProof::APPROVE, 'current', GraphFixture::id(2))));
    }

    public static function claimScopes(): iterable
    {
        yield 'actor' => ['actor_user_id', GraphFixture::id(99)];
        yield 'site' => ['site_id', GraphFixture::id(99)];
        yield 'operation' => ['operation', CorrectionSourceProof::CREATE];
        yield 'key' => ['request_key', 'other'];
        yield 'already posted' => ['posted_at', '2026-12-03 00:00:00.000000'];
    }

    public function test_token_uses_hashes_only_and_binds_fresh_approval_context(): void
    {
        [$f, $tokens, $clock, $encrypter] = $this->tokens();
        $state = $f->proof->read($f->graph());
        $input = $f->request()->payload();
        $context = $f->posting($f->request());
        $plan = ['money' => ['retained' => '80']];
        $issued = $tokens->issue('APPROVAL', GraphFixture::id(20), GraphFixture::id(6), $input, $state, $context, $plan);
        $claims = json_decode($encrypter->decryptString($issued['preview_token']), true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(13, $claims);
        self::assertArrayNotHasKey('cash', $claims);
        self::assertArrayNotHasKey('posted_balance', $claims);
        self::assertArrayNotHasKey('accounts', $claims);
        self::assertSame(300, $claims['expires'] - $claims['issued']);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $tokens->confirm($issued['preview_token'], 'APPROVAL', GraphFixture::id(20), GraphFixture::id(6), $input, $state, $context, $plan));
        $context['cash']['posted_balance'] = '1001';
        $this->error('CORRECTION_PREVIEW_STALE', fn () => $tokens->confirmContext($issued['preview_token'], 'APPROVAL', GraphFixture::id(20), GraphFixture::id(6), $input, $state, $context));
    }

    #[DataProvider('tokenChanges')]
    public function test_token_rejects_scope_tamper_expiry_source_and_plan_changes(string $change, string $expected): void
    {
        [$f, $tokens, $clock, $encrypter] = $this->tokens();
        $state = $f->proof->read($f->graph());
        $input = $f->request()->payload();
        $context = $f->posting($f->request());
        $plan = ['retained' => '80'];
        $token = $tokens->issue('REQUEST', GraphFixture::id(20), GraphFixture::id(6), $input, $state, $context, $plan)['preview_token'];
        $purpose = 'REQUEST';
        $actor = GraphFixture::id(20);
        $shift = GraphFixture::id(6);
        switch ($change) {
            case 'actor': $actor = GraphFixture::id(99);
                break;
            case 'purpose': $purpose = 'APPROVAL';
                break;
            case 'shift': $shift = GraphFixture::id(99);
                break;
            case 'input': $input['reason'] = 'Changed';
                break;
            case 'tamper': $token = substr($token, 0, -4).'xxxx';
                break;
            case 'expiry': $clock->instant = $clock->instant->modify('+300 seconds');
                break;
            case 'plan': $plan['retained'] = '81';
                break;
            case 'source': $state = new EffectiveReceiptSnapshot([...$state->body, 'source_version' => 2]);
                break;
            case 'shape':
                $claims = json_decode($encrypter->decryptString($token), true, flags: JSON_THROW_ON_ERROR);
                $claims['cash'] = ['posted_balance' => '1000'];
                $token = $encrypter->encryptString(json_encode($claims, JSON_THROW_ON_ERROR));
                break;
        }
        $this->error($expected, fn () => $tokens->confirm($token, $purpose, $actor, $shift, $input, $state, $context, $plan));
    }

    public static function tokenChanges(): iterable
    {
        foreach (['actor', 'purpose', 'shift', 'input', 'tamper', 'shape'] as $name) {
            yield $name => [$name, 'CORRECTION_PREVIEW_INVALID'];
        }
        yield 'exact expiry boundary' => ['expiry', 'CORRECTION_PREVIEW_EXPIRED'];
        yield 'changed plan' => ['plan', 'CORRECTION_PREVIEW_STALE'];
        yield 'changed source' => ['source', 'CORRECTION_PREVIEW_STALE'];
    }

    public function test_request_and_approval_data_have_strict_separate_payloads(): void
    {
        $f = new GraphFixture;
        $request = $f->request('AMOUNT', ['reason' => '  sửa thực thu  ', 'evidence_refs' => [GraphFixture::id(31), GraphFixture::id(30)]]);
        self::assertSame('sửa thực thu', $request->values['reason']);
        self::assertSame([GraphFixture::id(30), GraphFixture::id(31)], $request->values['evidence_refs']);
        $approval = CorrectionApprovalData::from(['schema' => 1, 'correction_id' => GraphFixture::id(40), 'expected_version' => 1,
            'expected_source_version' => 1, 'expected_shift_id' => GraphFixture::id(6), 'preview_token' => 'encrypted']);
        self::assertSame('encrypted', $approval->previewToken);
        self::assertArrayNotHasKey('preview_token', $approval->payload());
        $this->error('CORRECTION_INPUT_INVALID', fn () => CorrectionRequestData::from([...$request->payload(), 'account_id' => GraphFixture::id(99)]));
    }

    private function tokens(): array
    {
        $f = new GraphFixture;
        $clock = new class implements Clock
        {
            public DateTimeImmutable $instant;

            public function __construct()
            {
                $this->instant = new DateTimeImmutable('2026-12-03T00:00:00Z');
            }

            public function now(): DateTimeImmutable
            {
                return $this->instant;
            }
        };
        $encrypter = new Encrypter(str_repeat('k', 32), 'AES-256-CBC');

        return [$f, new CorrectionPreviewToken($clock, new CanonicalPayload, $encrypter), $clock, $encrypter];
    }

    private function error(string $expected, callable $call): void
    {
        try {
            $call();
            self::fail('Expected '.$expected);
        } catch (DomainError $error) {
            self::assertSame($expected, $error->errorCode);
        }
    }
}

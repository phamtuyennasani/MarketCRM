<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\PaymentReceipt;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use App\Modules\Payments\CashClose\Services\CashCloseRows;
use App\Modules\Payments\CashClose\Services\CashHandoverSourceProof;
use App\Modules\Payments\CashClose\Services\CashHandoverState;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Errors\DomainError;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CashOpeningCommand;

/** Actual B13-B17 commands; the existing internal opening harness is not public B19 activation acceptance. */
final class HandoverSourceProofTest extends CashCloseCommandTestCase
{
    /** @return array{receipt_id:string,source_id:?string,handover_id:string} */
    private function actualReceipt(string $destination = 'NEXT_SHIFT'): array
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $receiver = $this->actor;
        if ($destination === 'MANAGER') {
            $receiver = User::factory()->create();
            $receiver->roles()->attach(Role::query()->where('code', 'manager')->sole());
            $receiver->sites()->attach($this->site);
        }
        $created = app(CreateCashHandover::class)->handle($this->actor, 'proof-handover-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'proof-handover-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => $destination, 'recipient_id' => $receiver->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
        $received = app(ReceiveCashHandover::class)->handle($receiver, 'proof-handover-receive', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'actual_amount' => '500000', 'same_keeper_recount' => $receiver->is($this->actor),
            'evidence_note' => 'Người nhận đếm thật, xác nhận số tiền và trách nhiệm giữ tiền.']);

        return ['receipt_id' => $received['document_id'], 'source_id' => $received['cash_source_id'], 'handover_id' => $created['document_id']];
    }

    /** @param list<string> $sources */
    private function nextCash(string $amount = '0', array $sources = []): CashSession
    {
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'proof-next-period', ['start_date' => '2026-12-05', 'end_date' => '2026-12-06']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'proof-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $opened = app(CashOpeningCommand::class)->handle($this->actor, 'proof-next-open', $this->site->id, $period['document_id'],
            ['opening_amount' => $amount, 'cash_source_ids' => $sources]);
        $this->checkoutSession = CashSession::query()->whereKey($opened['cash_session_id'])->firstOrFail();
        $this->shift = $this->checkoutSession->shift_id;

        return $this->checkoutSession;
    }

    /** @return array<string,mixed> */
    private function proof(string $receipt): array
    {
        return app(ReadSnapshot::class)->run(fn (): array => app(CashHandoverSourceProof::class)->receipt($receipt));
    }

    /** @param array<string,mixed> $receipt
     * @return list<array<string,mixed>>
     */
    private function uses(array $receipt): array
    {
        return app(ReadSnapshot::class)->run(fn (): array => app(CashHandoverSourceProof::class)->uses($receipt));
    }

    public function test_unused_actual_receipt_proves_immutable_origin_and_reads_without_mutation(): void
    {
        $fixture = $this->actualReceipt();
        $before = $this->rowDigests();
        $proof = $this->proof($fixture['receipt_id']);
        $this->assertSame('500000', $proof['accepted_amount']);
        $this->assertSame($this->checkoutSession->id, $proof['cash_session_id']);
        $this->assertSame($this->actor->id, $proof['receiver_id']);
        $this->assertSame([], $this->uses($proof));
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_manager_receipt_never_becomes_a_site_funding_source(): void
    {
        $fixture = $this->actualReceipt('MANAGER');
        $this->assertNull($fixture['source_id']);
        $receipt = app(ReadSnapshot::class)->run(fn (): array => app(CashCloseRows::class)->row('cash_handover_receipts', $fixture['receipt_id'], 'mysql_report'));
        $this->assertSame([], $this->uses($receipt));
        $this->rejectRead(fn () => $this->proof($fixture['receipt_id']));
    }

    public function test_opening_use_has_full_original_claim_proof_and_source_is_consumed_once(): void
    {
        $fixture = $this->actualReceipt();
        $proof = $this->proof($fixture['receipt_id']);
        $target = $this->nextCash('500000', [$fixture['source_id']]);
        $uses = $this->uses($proof);
        $this->assertCount(1, $uses);
        $this->assertSame(['OPENING', '500000', $target->id], [$uses[0]['purpose'], $uses[0]['amount'], $uses[0]['cash_session_id']]);
        $graph = app(ReadSnapshot::class)->run(fn (): array => app(CashHandoverState::class)->read(CashHandover::query()->findOrFail($fixture['handover_id'])));
        $this->assertCount(1, $graph['source_uses']);
        $this->domain('CASH_SOURCE_USED', fn () => app(FundCashSession::class)->handle($this->actor, 'proof-use-again',
            $this->fundInput($target->fresh(), CashSource::query()->findOrFail($fixture['source_id']))));
    }

    public function test_funding_use_keeps_its_historical_result_after_a_later_cash_event(): void
    {
        $fixture = $this->actualReceipt();
        $proof = $this->proof($fixture['receipt_id']);
        $target = $this->nextCash();
        app(FundCashSession::class)->handle($this->actor, 'proof-fund', $this->fundInput($target, CashSource::query()->findOrFail($fixture['source_id'])));
        $first = $this->uses($proof);
        $other = $this->confirmedSource('100000', 'proof-other-funding');
        app(FundCashSession::class)->handle($this->actor, 'proof-fund-later', $this->fundInput($target->fresh(), $other));
        $this->assertSame($first, $this->uses($proof));
        $this->assertSame('600000', $target->fresh()->posted_balance);
    }

    public function test_funding_historical_version_accounts_for_a_prior_applied_cash_correction(): void
    {
        $fixture = $this->actualReceipt();
        $proof = $this->proof($fixture['receipt_id']);
        $target = $this->nextCash();
        $collected = $this->collect('200000', 'proof-target-collection');
        $receipt = PaymentReceipt::query()->whereKey($collected['receipt_id'])->firstOrFail();
        $correction = $this->createCorrection($this->correctionAmountInput($receipt, '100000'), 'proof-target-correction');
        $this->approveCorrection($correction, 'proof-target-correction-approve');
        app(FundCashSession::class)->handle($this->actor, 'proof-fund-after-correction',
            $this->fundInput($target->fresh(), CashSource::query()->findOrFail($fixture['source_id'])));
        $this->assertSame([4, '3', '600000'], [$target->fresh()->version, (string) $target->fresh()->last_sequence, $target->fresh()->posted_balance]);
        $this->assertCount(1, $this->uses($proof));
    }

    /** @return iterable<string,array{string,string}> */
    public static function corruptUses(): iterable
    {
        yield 'fund payload hash' => ['FUNDING', 'hash'];
        yield 'fund original result' => ['FUNDING', 'result'];
        yield 'fund wrong actor' => ['FUNDING', 'actor'];
        yield 'fund wrong quantity' => ['FUNDING', 'amount'];
        yield 'opening payload hash' => ['OPENING', 'hash'];
        yield 'opening original result' => ['OPENING', 'result'];
    }

    #[DataProvider('corruptUses')]
    public function test_privileged_corruption_of_use_or_original_claim_is_detected_without_writes(string $purpose, string $corruption): void
    {
        $fixture = $this->actualReceipt();
        $proof = $this->proof($fixture['receipt_id']);
        $target = $purpose === 'OPENING' ? $this->nextCash('500000', [$fixture['source_id']]) : $this->nextCash();
        if ($purpose === 'FUNDING') {
            app(FundCashSession::class)->handle($this->actor, 'proof-fund', $this->fundInput($target, CashSource::query()->findOrFail($fixture['source_id'])));
        }
        $operation = $purpose === 'OPENING' ? 'shifts.open' : 'cash.sessions.fund';
        $key = $purpose === 'OPENING' ? 'proof-next-open' : 'proof-fund';
        if ($corruption === 'hash') {
            DB::table('request_results')->where('operation', $operation)->where('request_key', $key)->update(['payload_hash' => str_repeat('a', 64)]);
        } elseif ($corruption === 'result') {
            $claim = DB::table('request_results')->where('operation', $operation)->where('request_key', $key)->firstOrFail();
            $payload = json_decode($claim->result_payload, true, flags: JSON_THROW_ON_ERROR);
            $payload['unexpected_customer_id'] = $this->customer->id;
            DB::table('request_results')->where('id', $claim->id)->update(['result_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        } else {
            $changes = $corruption === 'actor' ? ['actor_id' => User::factory()->create()->id] : ['amount' => '499999'];
            DB::table('cash_source_uses')->where('cash_source_id', $fixture['source_id'])->update($changes);
        }
        // Raw SQL represents privileged corruption, not an HTTP-controlled ability to alter committed records.
        $this->rejectRead(fn () => $this->uses($proof));
    }

    public function test_target_scope_and_ancestor_self_cycle_are_rejected_before_funding(): void
    {
        $fixture = $this->actualReceipt();
        $proof = $this->proof($fixture['receipt_id']);
        $target = $this->nextCash();
        $other = Site::factory()->create();
        $this->rejectRead(fn () => app(ReadSnapshot::class)->run(fn (): array => app(CashHandoverSourceProof::class)
            ->fundingReceipt($fixture['receipt_id'], $other->id, $target->id)));
        $this->rejectRead(fn () => app(ReadSnapshot::class)->run(fn (): array => app(CashHandoverSourceProof::class)
            ->fundingReceipt($fixture['receipt_id'], $this->site->id, $proof['cash_session_id'])));
    }

    public function test_corrupt_original_receipt_claim_cannot_prove_an_unused_cash_source(): void
    {
        $fixture = $this->actualReceipt();
        DB::table('request_results')->where('operation', 'cash.handovers.receive')->where('request_key', 'proof-handover-receive')
            ->update(['payload_hash' => str_repeat('a', 64)]);
        $this->rejectRead(fn () => $this->proof($fixture['receipt_id']));
    }

    public function test_corrupt_ancestor_cycle_is_rejected_before_recursive_origin_proof(): void
    {
        $fixture = $this->actualReceipt();
        // Privileged SQL can alter a structurally valid link; ancestry must reject it before recursion.
        DB::table('cash_source_uses')->where('cash_session_id', $this->checkoutSession->id)->where('purpose', 'OPENING')
            ->update(['cash_source_id' => $fixture['source_id']]);
        $before = $this->rowDigests();
        $this->domain('CASH_HANDOVER_SOURCE_CYCLE', fn () => $this->proof($fixture['receipt_id']));
        $this->assertSame($before, $this->rowDigests());
    }

    private function rejectRead(Closure $read): void
    {
        $before = $this->rowDigests();
        try {
            $read();
            $this->fail('Unproven committed source must be rejected.');
        } catch (DomainError $error) {
            $this->assertSame(409, $error->httpStatus);
        }
        $this->assertSame($before, $this->rowDigests());
    }
}

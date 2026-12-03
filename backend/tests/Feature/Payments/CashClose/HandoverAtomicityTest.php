<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashHandoverLine;
use App\Modules\Payments\CashClose\Actions\CreateCashHandover;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\SendCashHandover;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class HandoverAtomicityTest extends CashCloseCommandTestCase
{
    #[DataProvider('faults')]
    public function test_actual_receipt_source_line_and_outbox_roll_back_together_then_same_key_retries_once(string $fault): void
    {
        $this->prepareCheckout();
        $this->collect('500000');
        $count = $this->closeCashCount($this->beginCashCount());
        $created = app(CreateCashHandover::class)->handle($this->actor, 'atomic-handover-create', ['cash_count_id' => $count->id, 'expected_version' => $count->version]);
        app(SendCashHandover::class)->handle($this->actor, 'atomic-handover-send', ['handover_id' => $created['document_id'], 'expected_version' => 1,
            'lines' => [['destination_type' => 'NEXT_SHIFT', 'recipient_id' => $this->actor->id, 'amount' => '500000']]]);
        $line = CashHandoverLine::query()->where('handover_id', $created['document_id'])->sole();
        $input = ['handover_line_id' => $line->id, 'expected_version' => 1, 'actual_amount' => '400000', 'same_keeper_recount' => true,
            'evidence_note' => 'Đếm lại và xác nhận trách nhiệm số tiền thực nhận qua ca.'];
        $before = $this->rowDigests();
        $active = true;
        $hit = false;
        DB::listen(function (QueryExecuted $query) use ($fault, &$active, &$hit): void {
            $sql = strtolower($query->sql);
            $matches = match ($fault) {
                'RECEIPT' => str_starts_with($sql, 'insert into `cash_handover_receipts`'),
                'SOURCE' => str_starts_with($sql, 'insert into `cash_sources`'),
                'LINE' => str_starts_with($sql, 'update `cash_handover_lines`'),
                default => str_starts_with($sql, 'insert ignore into `notification_events`'),
            };
            if ($active && $matches) {
                $hit = true;
                throw new RuntimeException('B17_INJECTED_RECEIPT_WRITE');
            }
        });
        try {
            app(ReceiveCashHandover::class)->handle($this->actor, 'atomic-handover-receive', $input);
            $this->fail('The failure did not run after the real write.');
        } catch (RuntimeException $error) {
            $this->assertSame('B17_INJECTED_RECEIPT_WRITE', $error->getMessage());
        } finally {
            $active = false;
        }
        $this->assertTrue($hit);
        $this->assertSame($before, $this->rowDigests());
        $result = app(ReceiveCashHandover::class)->handle($this->actor, 'atomic-handover-receive', $input);
        $this->assertSame('400000', $result['accepted_amount']);
        $this->assertSame('100000', $line->fresh()->outstanding_amount);
        $this->assertSame(1, DB::table('cash_handover_receipts')->count());
        $this->assertSame(1, DB::table('cash_sources')->where('source_kind', 'HANDOVER_RECEIPT')->count());
        $beforeReplay = $this->rowDigests();
        $this->assertRefundResult($result, app(ReceiveCashHandover::class)->handle($this->actor, 'atomic-handover-receive', $input));
        $this->assertSame($beforeReplay, $this->rowDigests());
    }

    public static function faults(): iterable
    {
        yield 'after insert receipt' => ['RECEIPT'];
        yield 'after insert actual source' => ['SOURCE'];
        yield 'after line progression' => ['LINE'];
        yield 'after actual outbox insert' => ['OUTBOX'];
    }
}

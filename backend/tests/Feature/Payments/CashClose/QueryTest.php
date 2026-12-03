<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Modules\Payments\CashClose\Actions\AcknowledgeCashDispute;
use App\Modules\Payments\CashClose\Actions\ReceiveCashHandover;
use App\Modules\Payments\CashClose\Actions\ResolveCashHandover;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;

final class QueryTest extends CashCloseApiTestCase
{
    public function test_mixed_receipt_and_responsibility_history_pages_are_bounded_complete_and_keep_real_money_separate(): void
    {
        $this->prepareCheckout();
        $receiver = $this->cashActor(['cash.handover']);
        [$handover, $line] = $this->sentHandover($receiver);
        app(ReceiveCashHandover::class)->handle($receiver, 'query-real-receive', ['handover_line_id' => $line->id,
            'expected_version' => 1, 'actual_amount' => '400000', 'evidence_note' => 'Thực nhận400000 đồng.']);
        app(AcknowledgeCashDispute::class)->handle($receiver, 'query-real-dispute', ['handover_line_id' => $line->id,
            'expected_version' => 2, 'amount' => '100000', 'reason' => 'Phần100000 chưa được giao.', 'evidence_note' => 'Đã đối chiếu cả hai bên.']);
        app(ResolveCashHandover::class)->handle($this->actor, 'query-real-resolve', ['handover_line_id' => $line->id,
            'expected_version' => 3, 'amount' => '100000', 'reason' => 'Ghi nhận trách nhiệm đối với phần chưa giao.',
            'evidence_note' => 'Biên bản xử lý được hai bên xác nhận.', 'responsible_user_id' => $this->actor->id]);
        $before = $this->rowDigests();
        $ids = [];
        for ($page = 1; $page <= 3; $page++) {
            $resource = app(CashCloseQuery::class)->handover($receiver, $handover->id, ['page' => $page, 'per_page' => 1]);
            $this->assertSame(['current_page' => $page, 'per_page' => 1, 'total' => 3, 'last_page' => 3], $resource['history_meta']);
            $history = [...$resource['receipts'], ...$resource['resolutions']];
            $this->assertCount(1, $history);
            $ids[] = $history[0]['id'];
            $this->assertSame(['400000', '100000', '0'], [$resource['lines'][0]['accepted_amount'],
                $resource['lines'][0]['documented_amount'], $resource['lines'][0]['outstanding_amount']]);
            $this->assertArrayNotHasKey('counted_amount', $resource);
            $this->assertStringNotContainsString('_manifest', json_encode($resource, JSON_THROW_ON_ERROR));
            $this->assertStringNotContainsString('payload_hash', json_encode($resource, JSON_THROW_ON_ERROR));
        }
        $this->assertCount(3, array_unique($ids));
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame('500000', $this->checkoutSession->fresh()->posted_balance);
    }
}

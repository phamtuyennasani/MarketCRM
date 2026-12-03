<?php

namespace Tests\Feature\Payments\Cash;

use App\Models\AuditLog;
use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\RequestResult;
use App\Modules\Cash\Actions\FundCashSession;
use App\Modules\Cash\Queries\CashReconciliation;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class AtomicityTest extends CashTestCase
{
    public static function points(): array
    {
        return ['event' => [CashEvent::class, 'created'], 'projection' => [CashSession::class, 'updated'],
            'result' => [RequestResult::class, 'updated'], 'final audit' => [AuditLog::class, 'created']];
    }

    #[DataProvider('points')]
    public function test_late_failure_rolls_back_use_event_projection_audit_and_request_then_retry_posts_once(string $model, string $event): void
    {
        $this->active();
        $session = $this->openCash();
        $source = $this->confirmedSource('125000');
        $input = $this->fundInput($session, $source);
        $before = $this->cashCounts();
        $snapshot = $session->getRawOriginal();
        $hook = 'eloquent.'.$event.': '.$model;
        $reached = false;
        Event::listen($hook, function (object $document) use (&$reached): void {
            $reached = ($document instanceof CashEvent && $document->event_type === 'FUNDING')
                || ($document instanceof CashSession && $document->last_sequence === '2')
                || ($document instanceof RequestResult && $document->operation === FundCashSession::OPERATION && $document->posted_at !== null)
                || ($document instanceof AuditLog && $document->operation === FundCashSession::OPERATION && $document->action === 'command.completed');
            if ($reached) {
                throw new RuntimeException('Injected late cash failure.');
            }
        });
        try {
            app(FundCashSession::class)->handle($this->actor, 'cash-atomic', $input);
            $this->fail('The intended late fault must escape the outer business transaction.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected late cash failure.', $error->getMessage());
        } finally {
            Event::forget($hook);
        }
        $this->assertTrue($reached);
        $this->assertSame($before, $this->cashCounts());
        $this->assertSame($snapshot, $session->fresh()->getRawOriginal());
        $result = app(FundCashSession::class)->handle($this->actor, 'cash-atomic', $input);
        $this->assertSame('125000', $result['posted_balance']);
        $this->assertSame($before['cash_events'] + 1, CashEvent::count());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
    }
}

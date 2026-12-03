<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashCount;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Data\CashCountData;
use App\Modules\Payments\CashClose\Math\CashCountCalculator;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;

final class CashCountCommands
{
    public function __construct(private CommandRunner $commands, private PaymentRuntime $runtime, private Access $access,
        private FullShiftCashLifecycle $lifecycle, private CashCountState $states, private CashCloseClaims $claims,
        private CashCountCalculator $math, private CashCloseRows $rows, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input, string $verb): array
    {
        $this->runtime->assertFull();
        $data = CashCloseInput::count($input, $verb);
        $scope = CashCount::query()->whereKey($data['cash_count_id'])->firstOrFail();
        $context = new CommandContext($actor->id, 'cash.counts.'.$verb, $key, $scope->site_id);

        return $this->commands->run($context, $data, function () use ($actor, $scope, $context, $data, $verb): array {
            $site = Site::query()->whereKey($scope->site_id)->lockForUpdate()->firstOrFail();
            Guard::check($site->is_active && $site->opening_status === 'READY_TO_OPERATE', 'CASH_SITE_NOT_READY');
            $shift = $this->lifecycle->lockShift($site, $scope->shift_id, 'COUNTING');
            $this->access->authorize($actor, 'cash.view', $site->id);
            $this->access->authorize($actor, in_array($verb, ['return', 'approve'], true) ? 'cash.count.approve' : 'cash.count', $site->id);
            $count = CashCount::query()->whereKey($scope->id)->lockForUpdate()->firstOrFail();
            $this->states->read($count, 'mysql', true);
            if ($count->version !== $data['expected_version']) {
                throw new DomainError('CASH_COUNT_VERSION_CONFLICT', 'Kiểm đếm quỹ đã đổi. Hãy tải lại và kiểm tra số tiền.');
            }
            Guard::check($count->version < 4294967295 && $count->status === (in_array($verb, ['save', 'submit'], true) ? 'DRAFT' : 'SUBMITTED'), 'CASH_COUNT_STATE_INVALID');
            $now = $this->clock->now();
            $before = ['status' => $count->status, 'version' => $count->version];
            if ($verb === 'save') {
                $calculated = $this->math->calculate(CashCountData::from([...$count->source_manifest['totals'], 'counted_amount' => $data['counted_amount']]));
                Guard::check($calculated['expected_amount'] === $count->expected_amount, 'CASH_COUNT_EXPECTED_CHANGED');
                $count->fill(['counted_amount' => $data['counted_amount'], 'difference_amount' => $calculated['difference_amount'],
                    'denominations' => $data['denominations'], 'reason' => $data['reason'], 'counted_by' => $actor->id, 'counted_at' => $now]);
            } elseif ($verb === 'return') {
                $count->fill(['status' => 'DRAFT', 'returned_by' => $actor->id, 'returned_at' => $now, 'return_reason' => $data['reason']]);
            } else {
                Guard::check($count->counted_amount !== null && ($count->difference_amount === '0' || $count->reason !== null), 'CASH_COUNT_VARIANCE_REASON_REQUIRED');
                if ($verb === 'submit') {
                    $count->fill(['status' => 'SUBMITTED', 'submitted_by' => $actor->id, 'submitted_at' => $now]);
                } else {
                    $count->fill(['status' => 'APPROVED', 'approved_by' => $actor->id, 'approved_at' => $now,
                        'approved_version' => $count->version + 1, 'approved_fingerprint' => $this->states->approvalFingerprint($this->rows->normalize($count->getAttributes()))]);
                }
            }
            $count->version++;
            $request = $this->claims->id($context);
            $result = CashCloseClaims::result(['id' => $count->id, 'status' => $count->status, 'version' => $count->version, 'site_id' => $count->site_id]);
            $manifest = $this->claims->manifest($context, $data, $result);
            $history = $count->current_manifest['history'];
            $history[] = ['request_result_id' => $request, 'claim' => $manifest];
            $count->fill(['current_request_result_id' => $request, 'current_manifest' => ['history' => $history]]);
            if ($verb === 'approve') {
                $count->fill(['approve_request_result_id' => $request, 'approval_manifest' => $manifest]);
            }
            $count->save();
            $this->states->assertPosting($count, $context);
            $this->audit->record($context, 'cash.counts.'.$verb, $before, $result, $count->id);

            return $result;
        }, fn (array $result) => app(CashCloseResultLookup::class)->authorizeResult($actor, $context, $result));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashCount;
use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashHandoverReceipt;
use App\Models\CashHandoverResolution;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class CashCloseResultLookup
{
    public const OPERATIONS = ['cash.counts.save', 'cash.counts.submit', 'cash.counts.return', 'cash.counts.approve',
        'cash.handovers.create', 'cash.handovers.save', 'cash.handovers.send', 'cash.handovers.release',
        'cash.handovers.receive', 'cash.handovers.dispute', 'cash.handovers.resolve'];

    public function __construct(private Access $access, private PaymentRuntime $runtime, private CashCountState $counts,
        private CashHandoverState $handovers, private ReadSnapshot $snapshots, private CanonicalPayload $canonical) {}

    /** Before a reference is available, this checks only current site access; ownership is checked below. */
    public function authorize(User $actor, string $siteId, string $operation): void
    {
        $this->runtime->assertFull();
        $permission = str_starts_with($operation, 'cash.counts.') ? 'cash.view'
            : ($operation === 'cash.handovers.resolve' ? 'cash.handover.resolve' : 'cash.handover');
        if (! $this->access->allows($actor, 'cash.view', $siteId) && ! $this->access->allows($actor, $permission, $siteId)) {
            throw new AuthorizationException('Bạn không còn quyền xem chứng từ này tại điểm.');
        }
    }

    /** @param array<string,mixed> $result */
    public function authorizeResult(User $actor, CommandContext $context, array $result): void
    {
        $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
        $pending = DB::transactionLevel() > 0 && $request->posted_at === null;
        if ($pending) {
            $this->verify($actor, $context->operation, $request->site_id, $request->id, $result, 'mysql', $context);
        } else {
            $this->read($actor, $context->operation, $request->site_id, $request->id, $result);
        }
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function read(User $actor, string $operation, string $siteId, string $requestId, array $result): array
    {
        return $this->snapshots->run(fn (): array => $this->verify($actor, $operation, $siteId, $requestId, $result, 'mysql_report'));
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function verify(User $actor, string $operation, string $siteId, string $requestId, array $result, string $connection, ?CommandContext $context = null): array
    {
        $this->authorize($actor, $siteId, $operation);
        $matches = [];
        if (str_starts_with($operation, 'cash.counts.')) {
            $count = CashCount::on($connection)->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)->firstOrFail();
            $graph = $context === null ? $this->counts->read($count, $connection) : $this->counts->assertPosting($count, $context, $connection);
            $matches = $graph['count']['current_manifest']['history'];
        } else {
            $source = match ($operation) {
                'cash.handovers.release' => CashHandoverLine::on($connection)->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)->firstOrFail(),
                'cash.handovers.receive' => CashHandoverReceipt::on($connection)->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)->firstOrFail(),
                'cash.handovers.dispute', 'cash.handovers.resolve' => CashHandoverResolution::on($connection)->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)->firstOrFail(),
                default => CashHandover::on($connection)->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)->firstOrFail(),
            };
            $header = $source instanceof CashHandover ? $source : CashHandover::on($connection)->findOrFail($source->handover_id);
            $graph = $context === null ? $this->handovers->read($header, $connection) : $this->handovers->assertPosting($header, $context, $connection);
            $matches = $graph['handover']['current_manifest']['history'];
            foreach ($graph['lines'] as $line) {
                if ($line['line_depth'] === 1) {
                    $matches[] = ['request_result_id' => $line['create_request_result_id'], 'claim' => $line['current_manifest']['creation']];
                }
            }
            foreach ($graph['receipts'] as $receipt) {
                $matches[] = ['request_result_id' => $receipt['request_result_id'], 'claim' => $receipt['receipt_manifest']['claim']];
            }
            foreach ($graph['resolutions'] as $resolution) {
                $matches[] = ['request_result_id' => $resolution['request_result_id'], 'claim' => $resolution['resolution_manifest']['claim']];
            }
        }
        $matches = array_values(array_filter($matches, fn (array $step): bool => $step['request_result_id'] === $requestId
            && $step['claim']['actor_id'] === $actor->id && $step['claim']['operation'] === $operation));
        Guard::check(count($matches) === 1 && $this->canonical->hash($result) === $this->canonical->hash($matches[0]['claim']['result']), 'CASH_CLOSE_RESULT_PROOF');

        return $matches[0]['claim']['result'];
    }
}

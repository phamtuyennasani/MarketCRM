<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashCount;
use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashHandoverReceipt;
use App\Models\CashHandoverResolution;
use App\Models\CashSource;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Cash\CashLocks;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Data\CashCloseInput;
use App\Modules\Payments\CashClose\Notifications\CashHandoverNotifications;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Support\Str;

final class CashHandoverCommands
{
    public function __construct(private CommandRunner $commands, private PaymentRuntime $runtime, private Access $access,
        private CashLocks $locks, private CashCloseClaims $claims, private CashCloseRows $rows, private CashCountState $counts,
        private CashHandoverState $states, private CanonicalPayload $canonical, private CashHandoverNotifications $notifications,
        private Clock $clock, private AuditWriter $audit) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input, string $verb): array
    {
        $this->runtime->assertFull();
        $headerCommand = in_array($verb, ['create', 'save', 'send'], true);
        $data = $headerCommand ? CashCloseInput::handover($input, $verb) : CashCloseInput::line($input, $verb);
        $scope = $verb === 'create' ? CashCount::query()->whereKey($data['cash_count_id'])->firstOrFail()
            : ($headerCommand ? CashHandover::query()->whereKey($data['handover_id'])->firstOrFail() : CashHandoverLine::query()->whereKey($data['handover_line_id'])->firstOrFail());
        $context = new CommandContext($actor->id, 'cash.handovers.'.$verb, $key, $scope->site_id);

        return $this->commands->run($context, $data, function () use ($actor, $data, $verb, $scope, $context, $headerCommand): array {
            $site = Site::query()->whereKey($scope->site_id)->lockForUpdate()->firstOrFail();
            Guard::check($site->is_active && $site->opening_status === 'READY_TO_OPERATE', 'CASH_SITE_NOT_READY');
            $this->runtime->active($site->id);
            $this->access->authorize($actor, $verb === 'resolve' ? 'cash.handover.resolve' : 'cash.handover', $site->id);
            if ($headerCommand || $verb === 'resolve') {
                $this->access->authorize($actor, 'cash.view', $site->id);
            }
            $result = $headerCommand ? $this->header($actor, $data, $verb, $context) : $this->line($actor, $data, $verb, $context);
            $this->audit->record($context, 'cash.handovers.'.$verb, after: $result, documentId: $result['document_id']);

            return $result;
        }, fn (array $result) => app(CashCloseResultLookup::class)->authorizeResult($actor, $context, $result));
    }

    /** @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function header(User $actor, array $data, string $verb, CommandContext $context): array
    {
        $request = $this->claims->id($context);
        if ($verb === 'create') {
            $count = CashCount::query()->whereKey($data['cash_count_id'])->lockForUpdate()->firstOrFail();
            $graph = $this->counts->read($count, 'mysql', true);
            $this->version($count->version, $data['expected_version']);
            Guard::check($count->status === 'POSTED' && ! CashHandover::query()->where('source_cash_count_id', $count->id)->exists(), 'CASH_HANDOVER_ALREADY_EXISTS');
            $id = (string) Str::uuid();
            $result = CashCloseClaims::result(['id' => $id, 'status' => 'DRAFT', 'version' => 1, 'site_id' => $count->site_id]);
            $claim = $this->claims->manifest($context, $data, $result);
            $header = CashHandover::query()->create(['id' => $id, 'code' => 'BGQ-'.strtoupper(substr($id, -12)), 'site_id' => $count->site_id,
                'source_cash_count_id' => $count->id, 'source_cash_session_id' => $count->cash_session_id,
                'source_shift_id' => $count->shift_id, 'source_period_id' => $count->business_period_id, 'source_count_status' => 'POSTED',
                'counted_amount' => $count->counted_amount, 'status' => 'DRAFT', 'version' => 1, 'created_by' => $actor->id,
                'create_request_result_id' => $request, 'current_request_result_id' => $request,
                'current_manifest' => ['history' => [['request_result_id' => $request, 'claim' => $claim]], 'draft_lines' => []]]);
        } else {
            $header = CashHandover::query()->whereKey($data['handover_id'])->lockForUpdate()->firstOrFail();
            $graph = $this->states->read($header, 'mysql', true)['count'];
            $this->version($header->version, $data['expected_version']);
            Guard::check($header->status === 'DRAFT', 'CASH_HANDOVER_PLAN_IMMUTABLE');
            $giver = $graph['cash_session']['responsible_user_id'];
            $total = BigInteger::zero();
            foreach ($data['lines'] as $line) {
                $this->locks->assignedActor($line['recipient_id'], $header->site_id);
                Guard::check($line['destination_type'] !== 'RETAINED' || $line['recipient_id'] === $giver, 'CASH_HANDOVER_RETAINED_HOLDER');
                Guard::check($line['destination_type'] !== 'MANAGER' || $line['recipient_id'] !== $giver, 'CASH_HANDOVER_SELF_RECEIVE');
                $total = $total->plus($line['amount']);
            }
            if ($verb === 'send') {
                Guard::check((string) $total === $header->counted_amount, 'CASH_HANDOVER_ALLOCATION_TOTAL');
                $this->locks->assignedActor($giver, $header->site_id);
            }
            $header->version++;
            $header->status = $verb === 'send' ? 'SENT' : 'DRAFT';
            $result = CashCloseClaims::result(['id' => $header->id, 'status' => $header->status, 'version' => $header->version, 'site_id' => $header->site_id]);
            $claim = $this->claims->manifest($context, $data, $result);
            $history = $header->current_manifest['history'];
            $history[] = ['request_result_id' => $request, 'claim' => $claim];
            $header->fill(['current_request_result_id' => $request, 'current_manifest' => ['history' => $history, 'draft_lines' => $data['lines']]]);
            if ($verb === 'send') {
                $lineFacts = [];
                foreach ($data['lines'] as $index => $line) {
                    $created = CashHandoverLine::query()->create([...$this->scope($header), 'id' => (string) Str::uuid(), 'line_no' => $index + 1,
                        'line_depth' => 0, 'parent_line_id' => null, 'parent_line_depth' => null, 'parent_destination_type' => null,
                        'destination_type' => $line['destination_type'], 'giver_id' => $giver, 'recipient_id' => $line['recipient_id'], 'custody_holder_id' => $giver,
                        'amount_sent' => $line['amount'], 'accepted_amount' => '0', 'documented_amount' => '0', 'outstanding_amount' => $line['amount'],
                        'status' => $line['destination_type'] === 'RETAINED' ? 'RETAINED' : 'SENT', 'version' => 1, 'created_by' => $actor->id,
                        'create_request_result_id' => $request, 'current_request_result_id' => $request, 'current_manifest' => ['creation' => $claim, 'claim' => $claim]]);
                    $lineFacts[] = array_intersect_key($this->rows->row('cash_handover_lines', $created->id, 'mysql'), array_flip(CashHandoverOrigin::LINE_FACTS));
                }
                $sent = ['sent_version' => $header->version, 'count_fingerprint' => $graph['count']['cutoff_fingerprint'], 'lines' => $lineFacts];
                $header->fill(['sent_by' => $actor->id, 'sent_at' => $this->clock->now(), 'sent_manifest' => $sent,
                    'sent_fingerprint' => $this->canonical->hash($sent), 'send_request_result_id' => $request]);
            }
            $header->save();
        }
        $this->states->assertPosting($header, $context);
        if ($verb === 'send') {
            $this->notifications->sent($header, $context);
        }

        return $result;
    }

    /** @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function line(User $actor, array $data, string $verb, CommandContext $context): array
    {
        $scope = CashHandoverLine::query()->whereKey($data['handover_line_id'])->firstOrFail();
        $header = CashHandover::query()->whereKey($scope->handover_id)->lockForUpdate()->firstOrFail();
        $graph = $this->states->read($header, 'mysql', true);
        Guard::check($header->status === 'SENT', 'CASH_HANDOVER_NOT_SENT');
        $line = CashHandoverLine::query()->whereKey($scope->id)->lockForUpdate()->firstOrFail();
        $parent = $line->parent_line_id === null ? null : CashHandoverLine::query()->whereKey($line->parent_line_id)->lockForUpdate()->firstOrFail();
        $this->version($line->version, $data['expected_version']);
        $this->locks->assignedActor($actor->id, $header->site_id);
        $request = $this->claims->id($context);
        if ($verb === 'release') {
            Guard::check($line->destination_type === 'RETAINED' && $line->line_depth === 0 && $line->custody_holder_id === $actor->id, 'CASH_HANDOVER_RELEASE_FORBIDDEN');
            $pending = BigInteger::zero();
            foreach ($graph['lines'] as $child) {
                if ($child['parent_line_id'] === $line->id) {
                    $pending = $pending->plus($child['outstanding_amount']);
                }
            }
            Guard::check(BigInteger::of($data['amount'])->isLessThanOrEqualTo(BigInteger::of($line->outstanding_amount)->minus($pending)), 'CASH_HANDOVER_RETAINED_CAP');
            $this->locks->assignedActor($data['recipient_id'], $header->site_id);
            Guard::check($data['destination_type'] !== 'MANAGER' || $data['recipient_id'] !== $actor->id, 'CASH_HANDOVER_SELF_RECEIVE');
            $id = (string) Str::uuid();
            $fields = [...$this->scope($header), 'id' => $id, 'line_no' => CashHandoverLine::query()->where('handover_id', $header->id)->max('line_no') + 1,
                'line_depth' => 1, 'parent_line_id' => $line->id, 'parent_line_depth' => 0, 'parent_destination_type' => 'RETAINED',
                'destination_type' => $data['destination_type'], 'giver_id' => $line->giver_id, 'recipient_id' => $data['recipient_id'],
                'custody_holder_id' => $line->giver_id, 'amount_sent' => $data['amount'], 'created_by' => $actor->id, 'create_request_result_id' => $request];
            $result = ['document_id' => $id, 'site_id' => $header->site_id, 'status' => 'SENT', 'version' => 1, 'handover_id' => $header->id,
                'handover_line_id' => $id, 'source_fingerprint' => $this->canonical->hash($fields)];
            $claim = $this->claims->manifest($context, $data, $result);
            CashHandoverLine::query()->create([...$fields, 'accepted_amount' => '0', 'documented_amount' => '0', 'outstanding_amount' => $data['amount'],
                'status' => 'SENT', 'version' => 1, 'current_request_result_id' => $request, 'current_manifest' => ['creation' => $claim, 'claim' => $claim]]);
            $this->project($line, '0', '0', false, $request, $claim);
        } else {
            $decision = $verb === 'resolve';
            Guard::check($decision || ($line->destination_type !== 'RETAINED' && $actor->id === $line->recipient_id), 'CASH_HANDOVER_RECIPIENT_REQUIRED');
            $amount = $data[$verb === 'receive' ? 'actual_amount' : 'amount'];
            Guard::check($line->outstanding_amount !== '0' && BigInteger::of($amount)->isLessThanOrEqualTo($line->outstanding_amount), 'CASH_HANDOVER_RECEIPT_CAP');
            if ($line->destination_type === 'RETAINED') {
                $pending = BigInteger::zero();
                foreach ($graph['lines'] as $child) {
                    if ($child['parent_line_id'] === $line->id) {
                        $pending = $pending->plus($child['outstanding_amount']);
                    }
                }
                Guard::check(BigInteger::of($amount)->isLessThanOrEqualTo(BigInteger::of($line->outstanding_amount)->minus($pending)), 'CASH_HANDOVER_RETAINED_CAP');
            }
            $facts = ['line_version_before' => $line->version, 'parent_version_before' => $parent?->version];
            $id = (string) Str::uuid();
            $now = $this->clock->now();
            if ($verb === 'receive') {
                Guard::check(($line->giver_id !== $actor->id && $data['same_keeper_recount'] === false)
                    || ($line->giver_id === $actor->id && $line->destination_type === 'NEXT_SHIFT' && $data['same_keeper_recount'] === true), 'CASH_HANDOVER_SELF_RECEIVE');
                $sourceId = $line->destination_type === 'NEXT_SHIFT' ? (string) Str::uuid() : null;
                $result = ['document_id' => $id, 'site_id' => $header->site_id, 'status' => 'POSTED', 'version' => 1, 'handover_id' => $header->id,
                    'handover_line_id' => $line->id, 'accepted_amount' => $amount, 'cash_source_id' => $sourceId, 'source_fingerprint' => $this->canonical->hash($facts)];
                $claim = $this->claims->manifest($context, $data, $result);
                $receipt = CashHandoverReceipt::query()->create([...$this->scope($header), 'id' => $id, 'code' => 'NBG-'.strtoupper(substr($id, -12)),
                    'handover_line_id' => $line->id, 'destination_type' => $line->destination_type, 'giver_id' => $line->giver_id, 'receiver_id' => $actor->id,
                    'accepted_amount' => $amount, 'confirmed_by' => $actor->id, 'confirmed_at' => $now, 'evidence_note' => $data['evidence_note'],
                    'same_keeper_recount' => $data['same_keeper_recount'], 'status' => 'POSTING', 'version' => 1, 'cash_source_id' => null,
                    'request_result_id' => $request, 'receipt_manifest' => ['claim' => $claim, 'facts' => $facts]]);
                if ($sourceId !== null) {
                    CashSource::query()->create(['id' => $sourceId, 'code' => 'NG-BG-'.strtoupper(substr($sourceId, -12)), 'site_id' => $header->site_id,
                        'source_kind' => 'HANDOVER_RECEIPT', 'confirmed_amount' => $amount, 'giver_id' => $line->giver_id, 'receiver_id' => $actor->id,
                        'confirmed_by' => $actor->id, 'confirmed_at' => $now, 'evidence_note' => $data['evidence_note'], 'status' => 'CONFIRMED', 'version' => 1,
                        'intended_shift_id' => null, 'intended_business_period_id' => null, 'request_result_id' => $request,
                        'handover_receipt_id' => $id, 'handover_destination_type' => 'NEXT_SHIFT']);
                }
                $receipt->fill(['status' => 'POSTED', 'cash_source_id' => $sourceId])->save();
            } else {
                if ($decision) {
                    $this->locks->assignedActor($data['responsible_user_id'], $header->site_id);
                }
                $result = ['document_id' => $id, 'site_id' => $header->site_id, 'status' => $decision ? 'RESOLVED_WITH_DISCREPANCY' : 'DISPUTED',
                    'version' => 1, 'handover_id' => $header->id, 'handover_line_id' => $line->id, 'source_fingerprint' => $this->canonical->hash($facts)];
                $claim = $this->claims->manifest($context, $data, $result);
                $resolution = CashHandoverResolution::query()->create([...$this->scope($header), 'id' => $id, 'code' => 'XBG-'.strtoupper(substr($id, -12)),
                    'handover_line_id' => $line->id, 'resolution_kind' => $decision ? 'RESPONSIBILITY_DECISION' : 'DISPUTE_ACK', 'amount' => $amount,
                    'responsible_user_id' => $decision ? $data['responsible_user_id'] : $line->giver_id, 'reason' => $data['reason'], 'evidence_note' => $data['evidence_note'],
                    'actor_id' => $actor->id, 'decided_at' => $now, 'request_result_id' => $request, 'version' => 1,
                    'resolution_manifest' => ['claim' => $claim, 'facts' => $facts]]);
            }
            $accepted = $verb === 'receive' ? $amount : '0';
            $documented = $decision ? $amount : '0';
            $this->project($line, $accepted, $documented, $verb === 'dispute', $request, $claim);
            if ($parent !== null) {
                $this->project($parent, $accepted, $documented, $verb === 'dispute', $request, $claim);
            }
        }
        $this->states->assertPosting($header, $context);
        if (isset($receipt)) {
            $this->notifications->received($receipt, $context);
        } elseif (isset($resolution)) {
            if ($verb === 'resolve') {
                $this->notifications->resolved($resolution, $context);
            } else {
                $this->notifications->discrepancy($resolution, $context);
            }
        }

        return $result;
    }

    /** @param array<string,mixed> $claim */
    private function project(CashHandoverLine $line, string $received, string $resolved, bool $dispute, string $request, array $claim): void
    {
        Guard::check($line->version < 4294967295, 'CASH_HANDOVER_VERSION_LIMIT');
        $accepted = (string) BigInteger::of($line->accepted_amount)->plus($received);
        $documented = (string) BigInteger::of($line->documented_amount)->plus($resolved);
        $outstanding = (string) BigInteger::of($line->amount_sent)->minus($accepted)->minus($documented);
        $line->fill(['accepted_amount' => $accepted, 'documented_amount' => $documented, 'outstanding_amount' => $outstanding,
            'status' => CashHandoverOrigin::status($accepted, $documented, $outstanding, $line->destination_type, $dispute || $line->status === 'DISPUTED'),
            'version' => $line->version + 1, 'current_request_result_id' => $request, 'current_manifest' => [...$line->current_manifest, 'claim' => $claim]])->save();
    }

    /** @return array<string,mixed> */
    private function scope(CashHandover $header): array
    {
        return ['handover_id' => $header->id, 'site_id' => $header->site_id, 'source_cash_session_id' => $header->source_cash_session_id,
            'source_shift_id' => $header->source_shift_id, 'source_period_id' => $header->source_period_id];
    }

    private function version(int $current, int $expected): void
    {
        if ($current !== $expected) {
            throw new DomainError('CASH_HANDOVER_VERSION_CONFLICT', 'Bàn giao đã đổi. Hãy tải lại trước khi xác nhận tiền thực nhận.');
        }
        Guard::check($current < 4294967295, 'CASH_HANDOVER_VERSION_LIMIT');
    }
}

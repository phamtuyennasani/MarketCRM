<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Queries;

use App\Models\CashFundMovement;
use App\Models\User;
use App\Modules\Cash\Queries\CashQuery;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Receivers get their own immutable remittance facts, never the source wallet aggregate. */
final class CashFundMovementQuery
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private CashWorkflowReadAccess $reads,
        private ReadSnapshot $snapshots, private CashFundMovementState $state, private CashQuery $cash) {}

    /** @param array<string,mixed> $input
     * @param  list<string>|null  $siteIds  Server-selected scope; never accepted from HTTP input.
     * @return array<string,mixed>
     */
    public function index(User $actor, array $input, ?array $siteIds = null): array
    {
        $this->runtime->assertFull();
        if (array_diff(array_keys($input), ['site_id', 'status', 'page', 'per_page']) !== []) {
            throw ValidationException::withMessages(['filters' => 'Bộ lọc nộp quỹ không được hỗ trợ.']);
        }
        $filters = Validator::make($input, ['site_id' => [$siteIds === null ? 'required' : 'prohibited', 'uuid'],
            'status' => ['nullable', Rule::in(['PENDING_CONFIRMATION', 'POSTED', 'CANCELLED'])]])->validate();
        if ($siteIds === null) {
            $siteId = $filters['site_id'] ?? null;
            if (! is_string($siteId)) {
                throw ValidationException::withMessages(['site_id' => 'Chọn sạp để xem chứng từ.']);
            }
            $siteIds = [strtolower($siteId)];
        }
        $page = PageParameters::fromArray($input);
        $this->listScope($actor, $siteIds);

        return $this->snapshots->run(function () use ($actor, $filters, $page, $siteIds): array {
            $scope = $this->listScope($actor, $siteIds);
            $query = CashFundMovement::on('mysql_report')->whereIn('site_id', $siteIds);
            if ($scope['restricted'] !== []) {
                $query->where(fn (Builder $query) => $query->whereIn('site_id', $scope['full'])
                    ->orWhere(fn (Builder $restricted) => $restricted->whereIn('site_id', $scope['restricted'])
                        ->where(fn (Builder $parties) => $parties->where('giver_id', $actor->id)->orWhere('recipient_id', $actor->id))));
            }
            if (isset($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            $total = (clone $query)->count();
            $data = [];
            foreach ($query->orderByDesc('created_at')->orderByDesc('id')->forPage($page->page, $page->perPage)->get(['id']) as $row) {
                $data[] = $this->inSnapshot($actor, $row->id);
            }

            return ['data' => $data, 'meta' => ['current_page' => $page->page, 'per_page' => $page->perPage,
                'total' => $total, 'last_page' => max(1, (int) ceil($total / $page->perPage))]];
        });
    }

    /** @return array<string,mixed> */
    public function show(User $actor, string $id): array
    {
        $this->runtime->assertFull();

        return $this->snapshots->run(fn (): array => $this->inSnapshot($actor, $id));
    }

    /** Only a cash viewer can prepare a new outgoing reservation.
     * @return array<string,mixed>
     */
    public function creation(User $actor, string $sessionId): array
    {
        $entry = $this->cash->session($actor, $sessionId);
        $this->access->authorize($actor, 'cash.remit', $entry['site_id']);

        return array_intersect_key($entry, array_flip(['cash_session_id', 'site_id', 'shift_id', 'state', 'version', 'posted_balance']));
    }

    /** @return array<string,mixed> */
    private function inSnapshot(User $actor, string $id): array
    {
        $scope = CashFundMovement::on('mysql_report')->whereKey($id)->firstOrFail(['id', 'site_id', 'giver_id', 'recipient_id']);
        $this->reads->related($actor, $scope->site_id, 'cash.remit', [$scope->giver_id, $scope->recipient_id]);
        $row = $this->state->read($scope->id)->body['movement'];
        $canRemit = $this->access->allows($actor, 'cash.remit', $row['site_id']);
        $delegate = $this->access->allows($actor, 'cash.view', $row['site_id'])
            && $this->access->allows($actor, 'cash.handover.resolve', $row['site_id']);
        $pending = $row['status'] === 'PENDING_CONFIRMATION';

        return [...CashCloseResource::fields($row, ['id', 'code', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id',
            'movement_kind', 'destination_type', 'giver_id', 'recipient_id', 'amount', 'reason', 'status', 'version', 'created_by', 'created_at',
            'actual_amount', 'remainder_not_delivered', 'confirmed_by', 'confirmed_at', 'cash_event_id', 'finalized_by', 'finalized_at',
            'finalization_reason', 'cancelled_by', 'confirmed_not_delivered']),
            'permissions' => ['confirm' => $pending && $canRemit && $actor->id === $row['recipient_id'],
                'cancel' => $pending && $canRemit && ($actor->id === $row['giver_id'] || $delegate)]];
    }

    /** @param list<string> $siteIds
     * @return array{full:list<string>,restricted:list<string>}
     */
    private function listScope(User $actor, array $siteIds): array
    {
        $scope = $this->access->siteAccess($actor, activeOnly: false);
        $full = $scope->sitesWith(['cash.view'])->modelKeys();
        $related = $scope->sitesWith(['cash.remit'])->modelKeys();
        if ($siteIds === [] || array_diff($siteIds, [...$full, ...$related]) !== []) {
            throw new AuthorizationException('Bạn không có quyền xem nộp tiền tại một hoặc nhiều sạp đã chọn.');
        }

        return ['full' => array_values(array_intersect($siteIds, $full)),
            'restricted' => array_values(array_diff($siteIds, $full))];
    }
}

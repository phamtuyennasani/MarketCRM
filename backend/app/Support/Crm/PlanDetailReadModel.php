<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\PurchasePlanLine;
use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use DateTimeZone;
use Illuminate\Database\Connection;
use stdClass;

/** ST010 selected plan and independently authorized actual receipt projection. */
final readonly class PlanDetailReadModel
{
    public const string BASIS = 'CURRENT_PLAN_AND_POSTED_RECEIPTS';

    public function __construct(private PlanDetailAccess $access, private PlanDetailSource $source,
        private ReadSnapshot $snapshot, private Clock $clock, private CanonicalPayload $canonical) {}

    /** @return array<string,mixed> */
    public function read(User $actor, string $kind, string $id): array
    {
        $scope = $this->access->scope($actor, $kind, $id);
        $result = $this->snapshot->run(function (Connection $db) use ($actor, $kind, $id, $scope): array {
            $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
            $facts = $this->source->capture($db, $kind, $id, $scope['site_id'], $scope['costs'], $asOf);
            $plan = $facts['plan'];
            $receipt = $facts['receipt'];
            $site = $plan->site->only(['id', 'code', 'name']);
            $supplier = $scope['supplier'] ? $db->table('suppliers')->where('id', $plan->supplier_id)->first(['id', 'code', 'name']) : null;
            $people = $scope['receipts'] ? $db->table('users')->whereIn('id', $facts['receipts']->pluck('received_by')->unique()->all())->get(['id', 'name'])->keyBy('id') : collect();
            $lines = [];
            $planned = $received = $remaining = '0.000';
            if ($kind === 'PLAN') {
                foreach ($facts['lines'] as $line) {
                    $left = $this->remainder($line->planned_qty, $line->received_qty);
                    $planned = $this->plus($planned, $line->planned_qty);
                    $received = $this->plus($received, $line->received_qty);
                    $remaining = $this->plus($remaining, $left);
                    $lines[] = ['id' => $line->id, 'product' => $line->product->only(['id', 'code', 'name']),
                        'planned_qty' => $line->planned_qty, 'received_qty' => $line->received_qty, 'remaining_qty' => $left,
                        'expected_date' => $line->expected_date->format('Y-m-d'), 'expected_cost_available' => $scope['costs'],
                        'optional_expected_cost' => $scope['costs'] ? $line->optional_expected_cost : null];
                }
            } else {
                if ($receipt === null) {
                    throw new DomainError('PLAN_DETAIL_SOURCE_INCONSISTENT', 'Thiếu phiếu nhận được yêu cầu.', 409);
                }
                $received = $receipt->total_qty;
                foreach ($receipt->lines as $line) {
                    $lines[] = ['id' => $line->id, 'product' => $line->product->only(['id', 'code', 'name']),
                        'planned_qty' => null, 'received_qty' => $line->accepted_qty, 'remaining_qty' => null,
                        'expected_date' => null, 'expected_cost_available' => false, 'optional_expected_cost' => null];
                }
            }
            $conditionTotals = ['SELLABLE' => '0.000', 'HOLD' => '0.000'];
            $history = [];
            $costTarget = null;
            $lotFingerprint = [];
            foreach ($facts['receipts'] as $actual) {
                $receiptLines = [];
                foreach ($actual->lines as $line) {
                    $lot = $line->lot;
                    if ($lot === null) {
                        throw new DomainError('PLAN_DETAIL_SOURCE_INCONSISTENT', 'Dòng thực nhận chưa có lô nguồn hợp lệ.', 409);
                    }
                    $cost = $scope['costs'] ? $lot->currentCostVersion : null;
                    if ($scope['costs'] && (($lot->cost_status === 'KNOWN' && ($cost === null || $cost->lot_id !== $lot->id))
                        || ($lot->cost_status === 'PENDING' && $lot->current_cost_version_id !== null))) {
                        throw new DomainError('PLAN_DETAIL_SOURCE_INCONSISTENT', 'Trạng thái giá lô chưa khớp nguồn giá hiện tại.', 409);
                    }
                    if ($scope['costs'] && $scope['cost_manage'] && $lot->cost_status === 'PENDING' && $costTarget === null) {
                        $costTarget = $lot->id;
                    }
                    $lotFingerprint[$lot->id] = ['lot' => $lot->getAttributes(), 'cost' => $cost?->getAttributes()];
                    if (! $scope['receipts']) {
                        continue;
                    }
                    $conditionTotals[$line->condition] = $this->plus($conditionTotals[$line->condition], $line->accepted_qty);
                    $receiptLines[] = ['id' => $line->id, 'product' => $line->product->only(['id', 'code', 'name']),
                        'condition' => $line->condition, 'accepted_qty' => $line->accepted_qty,
                        'remaining_before_qty' => $line->remaining_before_qty, 'over_received_qty' => $line->over_received_qty,
                        'discrepancy_note' => $line->discrepancy_note,
                        'lot' => ['id' => $lot->id, 'lot_code' => $lot->lot_code,
                            'origin_received_at' => $lot->origin_received_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                            'cost_available' => $scope['costs'], 'cost_status' => $scope['costs'] ? $lot->cost_status : null,
                            'cost_due_date' => $scope['costs'] ? $lot->cost_due_date?->format('Y-m-d') : null,
                            'unit_cost' => $scope['costs'] ? $cost?->unit_cost : null]];
                }
                if ($scope['receipts']) {
                    $person = $people->get($actual->received_by);
                    $history[] = ['id' => $actual->id, 'code' => $actual->code, 'receipt_channel' => $actual->receipt_channel,
                        'source_kind' => $facts['proofs'][$actual->id]['kind'], 'delivery_ref' => $actual->delivery_ref,
                        'received_at' => $actual->received_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
                        'received_by' => $person === null ? null : ['id' => (string) $person->id, 'name' => (string) $person->name],
                        'total_qty' => $actual->total_qty, 'has_discrepancy' => $actual->has_discrepancy, 'notes' => $actual->notes, 'lines' => $receiptLines];
                }
            }
            $document = $kind === 'PLAN'
                ? ['id' => $plan->id, 'code' => $plan->code, 'status' => $plan->status, 'version' => $plan->version, 'site' => $site,
                    'expected_date' => $plan->expected_date->format('Y-m-d'), 'notes' => $plan->notes,
                    'sent_at' => $plan->sent_at?->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    'closed_at' => $plan->closed_at?->utc()->format('Y-m-d\TH:i:s.u\Z'), 'close_reason' => $plan->close_reason]
                : ['id' => $receipt->id, 'code' => $receipt->code, 'status' => $receipt->status, 'version' => $receipt->version,
                    'site' => $site, 'expected_date' => null, 'notes' => $receipt->notes, 'sent_at' => null, 'closed_at' => null, 'close_reason' => null];
            $semantics = [
                'quantities' => 'Còn thiếu là tổng phần dương của dự kiến trừ thực nhận trên từng dòng; nhận vượt một mặt hàng không bù thiếu mặt hàng khác. Phiếu nhận mở riêng chỉ có lượng thực nhận, không giả dự kiến hoặc số còn thiếu.',
                'receipts' => 'Chỉ số thực nhận được đối chiếu nội bộ với phiếu nhận đã ghi sổ, lô nguồn và phát sinh kho. Lịch sử, điều kiện hàng và người nhận chỉ hiển thị khi có quyền xem phiếu nhận; không có quyền không có nghĩa là chưa nhận.',
                'prices' => 'Giá dự kiến kế hoạch khác giá vốn đã xác nhận. Giá và hạn giá hiển thị là metadata hiện tại của đúng lô nhận, giữ nguyên ngày nguồn và giá 0; không tự tính hạn hoặc suy giá từ kế hoạch.',
                'close_short' => 'Đóng thiếu chỉ kết thúc phần chờ giao. Giữ nguyên mọi lượng đã nhận, số còn thiếu và lịch sử; không tự tạo phiếu nhận, hao hụt, điều chỉnh hoặc phát sinh kho.',
            ];
            $public = ['as_of' => $asOf, 'basis' => self::BASIS, 'kind' => $kind, 'document' => $document,
                'scope' => ['site_id' => $scope['site_id'], 'label' => 'Chứng từ tại '.$site['name'].' trong phạm vi được phân quyền',
                    'supplier_available' => $scope['supplier'], 'costs_available' => $scope['costs'], 'receipts_available' => $scope['receipts']],
                'supplier' => $supplier === null ? null : (array) $supplier,
                'progress' => ['planned_available' => $kind === 'PLAN', 'received_available' => true, 'remaining_available' => $kind === 'PLAN',
                    'planned_qty' => $kind === 'PLAN' ? $planned : null, 'received_qty' => $received, 'remaining_qty' => $kind === 'PLAN' ? $remaining : null,
                    'condition_breakdown_available' => $scope['receipts'], 'sellable_qty' => $scope['receipts'] ? $conditionTotals['SELLABLE'] : null,
                    'hold_qty' => $scope['receipts'] ? $conditionTotals['HOLD'] : null],
                'lines' => $lines, 'receipts' => ['available' => $scope['receipts'], 'total' => $scope['receipts'] ? count($history) : null, 'rows' => $history],
                'permissions' => ['close_short' => $kind === 'PLAN' && $scope['active'] && $scope['manage']
                    && in_array($plan->status, ['SENT', 'PARTIAL'], true) && BigDecimal::of($remaining)->isPositive(),
                    'receive' => $kind === 'PLAN' && $scope['receive'] && in_array($plan->status, ['SENT', 'PARTIAL'], true),
                    'view_costs' => $scope['costs'], 'enter_costs' => $costTarget !== null],
                'cost_url' => $costTarget === null ? null : '/crm/lot-costs/'.$costTarget.'/focus?site_id='.rawurlencode($scope['site_id']),
                'semantics' => $semantics];
            $public['source_fingerprint'] = hash_hmac('sha256', $this->canonical->hash([
                'actor_id' => $actor->id, 'scope' => $scope, 'basis' => self::BASIS, 'document' => $document,
                'plan' => $plan->getAttributes(), 'lines' => $facts['lines']->map(static fn (PurchasePlanLine $line): array => $line->getAttributes())->all(),
                'proofs' => $facts['proofs'], 'lots' => $lotFingerprint, 'supplier' => $supplier === null ? null : (array) $supplier,
                'products' => $facts['lines']->map(static fn (PurchasePlanLine $line): array => $line->product->only(['id', 'code', 'name']))->all(),
                'people' => $people->map(static fn (stdClass $person): array => (array) $person)->all(), 'semantics' => $semantics,
            ]), (string) config('app.key'));

            return $public;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    private function plus(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)->plus($b)->toScale(3);
    }

    private function remainder(string $planned, string $received): string
    {
        $left = BigDecimal::of($planned)->minus($received);

        return $left->isNegative() ? '0.000' : (string) $left->toScale(3);
    }
}

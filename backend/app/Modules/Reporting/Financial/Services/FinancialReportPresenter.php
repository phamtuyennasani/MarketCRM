<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Models\User;
use App\Modules\Identity\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

/** Positive public field list: a new private proof field cannot become an API field. */
final class FinancialReportPresenter
{
    private const array FIELDS = ['row_type', 'id', 'source_id', 'site_id', 'site_name', 'business_period_id', 'shift_id', 'occurred_at', 'code',
        'status', 'basis', 'available', 'unavailable_reason', 'source_version', 'source_fingerprint', 'row_scope', 'activity_period_id',
        'receipt_id', 'receipt_kind', 'origin_period_id', 'posting_period_id', 'sale_id', 'decision_id', 'source_type', 'entry_type', 'sequence',
        'account_id', 'customer_id', 'customer_name', 'customer_code', 'collector_id', 'seller_id', 'actor_id', 'responsible_user_id',
        'cash_count_id', 'cash_session_id', 'handover_id', 'handover_line_id', 'cash_source_id', 'parent_line_id', 'line_depth', 'line_no',
        'giver_id', 'recipient_id', 'receiver_id', 'confirmed_by', 'decided_by', 'cashier_id', 'destination_type', 'resolution_kind', 'purpose', 'kind', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference',
        'created_at', 'posted_at', 'confirmed_at', 'decided_at', 'finalized_at', 'delivery_reference', 'same_keeper_recount',
        'amount', 'signed_amount', 'opening_amount', 'increase_amount', 'decrease_amount', 'movement_amount', 'closing_amount',
        'current_sale_amount', 'debt_collection_amount', 'historical_refund_amount', 'classified_received_amount', 'retained_amount', 'amount_tendered', 'change_amount',
        'correction_current_sale_delta', 'correction_debt_collection_delta', 'correction_refund_delta', 'correction_retained_delta',
        'opening_remaining_amount', 'approved_amount', 'actual_paid_amount', 'closing_remaining_amount', 'remaining_amount', 'reserved_amount', 'available_amount',
        'return_value', 'expected_amount', 'counted_amount', 'difference_amount', 'funding_amount', 'retained_receipts_amount', 'actual_payout_amount',
        'actual_remittance_amount', 'applied_retained_delta', 'sent_amount', 'amount_sent', 'accepted_amount', 'documented_amount', 'outstanding_amount',
        'unassigned_retained_amount', 'unused_next_shift_amount', 'used_next_shift_amount',
        'orders_count', 'raw_sales_qty', 'sold_qty', 'void_qty', 'returned_qty', 'net_sold_qty', 'return_sellable_qty', 'return_hold_qty', 'return_destroy_qty',
        'raw_sales_amount', 'sales_amount', 'void_amount', 'void_effective_amount', 'return_amount', 'return_base_amount', 'price_adjustment_amount',
        'price_correction_delta', 'linked_void_delta', 'linked_return_delta', 'net_sales_amount'];

    private const array NESTED = ['segments', 'entries', 'intents', 'payouts', 'children', 'receipts', 'resolutions', 'source_uses', 'activity_receipts', 'activity_resolutions'];

    public const array AMOUNT_LABELS = [
        'opening_amount' => 'Nợ/quỹ đầu', 'increase_amount' => 'Phát sinh tăng', 'decrease_amount' => 'Phát sinh giảm',
        'movement_amount' => 'Phát sinh có dấu', 'closing_amount' => 'Nợ cuối', 'current_sale_amount' => 'Thu tiền bán hiện tại',
        'debt_collection_amount' => 'Thu nợ', 'historical_refund_amount' => 'Tiền nhận lịch sử phải hoàn',
        'classified_received_amount' => 'Thu đã phân loại', 'retained_amount' => 'Tiền giữ lại', 'amount_tendered' => 'Khách đưa', 'change_amount' => 'Tiền thừa đã trả',
        'correction_current_sale_delta' => 'Sửa thu bán', 'correction_debt_collection_delta' => 'Sửa thu nợ', 'correction_refund_delta' => 'Sửa phần phải hoàn',
        'correction_retained_delta' => 'Sửa tiền giữ lại', 'opening_remaining_amount' => 'Nghĩa vụ đầu kỳ', 'approved_amount' => 'Duyệt trong kỳ',
        'actual_paid_amount' => 'Chi thật trong kỳ', 'closing_remaining_amount' => 'Nghĩa vụ cuối kỳ', 'remaining_amount' => 'Còn phải hoàn tại mốc',
        'reserved_amount' => 'Đang dành để giao', 'available_amount' => 'Còn khả dụng', 'return_value' => 'Giá trị chờ duyệt',
        'expected_amount' => 'Quỹ dự kiến', 'counted_amount' => 'Quỹ thực đếm', 'difference_amount' => 'Chênh đếm', 'funding_amount' => 'Cấp thêm quỹ',
        'retained_receipts_amount' => 'Tiền khách giữ lại trong quỹ', 'actual_payout_amount' => 'Hoàn thực chi', 'actual_remittance_amount' => 'Nộp quản lý thực giao',
        'applied_retained_delta' => 'Điều chỉnh áp vào đúng quỹ gốc', 'sent_amount' => 'Phân bổ gốc', 'amount_sent' => 'Số giao theo dòng',
        'accepted_amount' => 'Thực nhận', 'documented_amount' => 'Quyết định trách nhiệm', 'outstanding_amount' => 'Chưa giải quyết',
        'unassigned_retained_amount' => 'Người cũ còn giữ chưa phân bổ', 'unused_next_shift_amount' => 'Đã nhận chưa mở/cấp quỹ', 'used_next_shift_amount' => 'Đã vào quỹ đích',
        'net_sales_amount' => 'Doanh thu thuần', 'sales_amount' => 'Doanh số bán', 'return_amount' => 'Giá trị hàng trả',
        'price_adjustment_amount' => 'Điều chỉnh giá', 'net_sold_qty' => 'Khối lượng thuần', 'orders_count' => 'Số đơn',
    ];

    public function __construct(private Access $access) {}

    /** @param list<array<string,mixed>> $rows
     * @param  array<string,mixed>  $scope
     * @return list<array<string,mixed>>
     */
    public function rows(User $actor, Connection $db, array $rows, array $scope): array
    {
        $sites = $db->table('sites')->whereIn('id', $scope['site_ids'])->get(['id', 'name'])->keyBy('id');
        $periods = $db->table('business_periods')->get(['id', 'label'])->keyBy('id');
        $customerIds = $userIds = [];
        $find = function (array $values) use (&$find, &$customerIds, &$userIds): void {
            foreach ($values as $key => $value) {
                if ($key === 'customer_id' && is_string($value)) {
                    $customerIds[$value] = true;
                }
                if (in_array($key, ['collector_id', 'seller_id', 'actor_id', 'responsible_user_id', 'giver_id', 'recipient_id', 'receiver_id', 'confirmed_by', 'decided_by', 'cashier_id'], true) && is_string($value)) {
                    $userIds[$value] = true;
                }
                if (is_array($value)) {
                    $find($value);
                }
            }
        };
        $find($rows);
        $customers = $scope['customer_details'] ? $db->table('customers')->whereIn('id', array_keys($customerIds))->get(['id', 'code', 'name'])->keyBy('id') : collect();
        $users = $db->table('users')->whereIn('id', array_keys($userIds))->get(['id', 'name'])->keyBy('id');
        $enrich = function (array $public) use (&$enrich, $customers, $users, $periods): array {
            if (isset($public['customer_id'])) {
                $public['customer_name'] = $customers->get($public['customer_id'])?->name;
                $public['customer_code'] = $customers->get($public['customer_id'])?->code;
            }
            foreach (['collector_id', 'seller_id', 'actor_id', 'responsible_user_id', 'giver_id', 'recipient_id', 'receiver_id', 'confirmed_by', 'decided_by', 'cashier_id'] as $field) {
                if (isset($public[$field])) {
                    $public[str_ends_with($field, '_id') ? substr($field, 0, -3).'_name' : $field.'_name'] = $users->get($public[$field])?->name;
                }
            }
            $public['period_label'] = $periods->get($public['business_period_id'] ?? '')?->label;
            foreach (self::NESTED as $key) {
                if (isset($public[$key])) {
                    $public[$key] = array_map($enrich, $public[$key]);
                }
            }

            return $public;
        };
        $result = [];
        foreach ($rows as $row) {
            $public = $enrich($this->safe($row, $scope));
            $site = $sites->get($row['site_id'] ?? '');
            $public['site_name'] = $site === null ? ($row['site_name'] ?? '') : $site->name;
            $public['period_label'] = $periods->get($row['business_period_id'] ?? $row['period']['id'] ?? '')?->label;
            if (isset($public['customer_id'])) {
                $public['customer_name'] = $customers->get($public['customer_id'])?->name;
                $public['customer_code'] = $customers->get($public['customer_id'])?->code;
            }
            foreach (['collector', 'seller', 'actor', 'responsible_user', 'giver', 'recipient', 'receiver'] as $party) {
                if (isset($public[$party.'_id'])) {
                    $public[$party.'_name'] = $users->get($public[$party.'_id'])?->name;
                }
            }
            $public['label'] = $row['code'] ?? match ($row['row_type']) {
                'ACCOUNT' => 'Sổ công nợ', 'REVENUE' => $row['product']['name'] ?? 'Doanh thu', 'RECEIPT' => 'Phiếu thu',
                'CORRECTION' => 'Quyết định sửa phiếu', 'OBLIGATION' => 'Nghĩa vụ hoàn', 'PENDING_RETURN' => 'Hàng trả chờ duyệt',
                'SESSION' => 'Phiên quỹ', 'HANDOVER_ROOT' => 'Bàn giao '.$row['destination_type'], default => 'Chứng từ',
            };
            if ($row['row_type'] === 'REVENUE') {
                $public['product'] = array_intersect_key($row['product'], array_flip(['id', 'code', 'name']));
            }
            $public['amounts'] = [];
            foreach (self::AMOUNT_LABELS as $key => $label) {
                if (array_key_exists($key, $public)) {
                    $public['amounts'][] = ['key' => $key, 'label' => $label, 'value' => $public[$key],
                        'unit' => str_ends_with($key, '_qty') ? 'kg' : ($key === 'orders_count' ? 'count' : 'VND')];
                }
            }
            $public['source_refs'] = $this->references($actor, $row, $scope);
            $result[] = $public;
        }

        return $result;
    }

    /** @param array<string,mixed> $row
     * @param  array<string,mixed>  $scope
     * @return array<string,mixed>
     */
    private function safe(array $row, array $scope): array
    {
        $public = [];
        foreach (self::FIELDS as $key) {
            if (! array_key_exists($key, $row) || (! is_scalar($row[$key]) && $row[$key] !== null)) {
                continue;
            }
            if (! $scope['customer_details'] && in_array($key, ['customer_id', 'customer_name', 'customer_code', 'account_id', 'recipient_reference', 'beneficiary_key', 'delivery_reference'], true)) {
                continue;
            }
            if (! $scope['sale_details'] && in_array($key, ['sale_id', 'seller_id'], true)) {
                continue;
            }
            if (! $scope['cash_details'] && in_array($key, ['cash_count_id', 'cash_session_id', 'cash_source_id'], true)) {
                continue;
            }
            $public[$key] = $row[$key];
            if (str_ends_with($key, '_at') && is_string($row[$key])) {
                $public[$key] = CarbonImmutable::parse($row[$key], 'UTC')->format('Y-m-d\TH:i:s.u\Z');
            }
        }
        foreach (self::NESTED as $key) {
            if (isset($row[$key]) && is_array($row[$key])) {
                $public[$key] = array_map(fn (array $child): array => $this->safe($child, $scope), array_values($row[$key]));
            }
        }

        return $public;
    }

    /** @param array<string,mixed> $row
     * @param  array<string,mixed>  $scope
     * @return list<array<string,mixed>>
     */
    private function references(User $actor, array $row, array $scope): array
    {
        $site = $row['site_id'] ?? null;
        if (! is_string($site)) {
            return [];
        }
        $refs = [];
        $add = function (string $type, mixed $id, string $label, string $permission, string $prefix) use (&$refs, $actor, $site): void {
            if (! is_string($id)) {
                return;
            }
            $canView = $this->access->allows($actor, $permission, $site);
            $refs[$type.'|'.$id] = ['type' => $type, 'id' => $id, 'label' => $label, 'site_id' => $site,
                'can_view' => $canView, 'route' => $canView ? $prefix.$id : null];
        };
        match ($row['row_type']) {
            'ACCOUNT' => $add('CUSTOMER_ACCOUNT', $row['account_id'] ?? null, 'Mở sổ công nợ', 'payments.view', '/crm/customer-accounts/'),
            'RECEIPT' => $add('PAYMENT_RECEIPT', $row['source_id'], 'Mở phiếu thu', 'payments.view', '/crm/payment-receipts/'),
            'CORRECTION' => $add('SETTLEMENT_CORRECTION', $row['source_id'], 'Mở quyết định sửa', 'payments.view', '/crm/settlement-corrections/'),
            'OBLIGATION' => $add('REFUND_OBLIGATION', $row['source_id'], 'Mở nghĩa vụ hoàn', 'payments.view', '/crm/refund-obligations/'),
            'PENDING_RETURN' => $add('RETURN_FINANCIAL_RESOLUTION', $row['source_id'], 'Mở quyết định F/C', 'payments.view', '/crm/return-financial-resolutions/'),
            'SESSION' => $add('CASH_SESSION', $row['source_id'], 'Mở phiên quỹ', 'cash.view', '/crm/cash-sessions/'),
            'HANDOVER_ROOT' => $add('CASH_HANDOVER', $row['handover_id'], 'Mở bàn giao', 'cash.view', '/crm/cash-handovers/'),
            default => null,
        };
        if ($scope['cash_details'] && isset($row['cash_count_id'])) {
            $add('CASH_COUNT', $row['cash_count_id'], 'Mở biên bản gốc', 'cash.view', '/crm/cash-counts/');
        }
        if ($row['row_type'] === 'OBLIGATION' && isset($row['decision_id'])) {
            if ($row['source_type'] === 'CORRECTION') {
                $add('SETTLEMENT_CORRECTION', $row['decision_id'], 'Mở quyết định sửa tạo nghĩa vụ', 'payments.view', '/crm/settlement-corrections/');
            } else {
                $add('RETURN_FINANCIAL_RESOLUTION', $row['decision_id'], 'Mở quyết định hoàn/giảm nợ', 'payments.view', '/crm/return-financial-resolutions/');
            }
        }
        if ($scope['sale_details'] && isset($row['sale_id'])) {
            $add('SALE', $row['sale_id'], 'Mở đơn bán', 'sales.view', '/crm/sales/');
        }
        if ($row['row_type'] === 'REVENUE') {
            foreach ($row['source_refs'] ?? [] as $ref) {
                $refs[$ref['type'].'|'.$ref['id']] = array_intersect_key($ref, array_flip(['type', 'id', 'site_id', 'posted_at', 'can_view', 'route']));
            }
        }

        return array_values($refs);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Resources;

use App\Support\Display\MoneyFormatter;

final class ReportLabels
{
    public const array KINDS = ['dashboard' => 'Tổng quan bán hàng', 'sales' => 'Bán hàng theo kỳ ca',
        'stock' => 'Nhập xuất tồn', 'costs' => 'Giá vốn và lãi gộp', 'waste' => 'Hao hụt', 'transfers' => 'Điều chuyển'];

    public const array MONEY_FIELDS = [
        'raw_sales_amount', 'sales_amount', 'void_amount', 'return_amount', 'void_effective_amount',
        'price_adjustment_amount', 'net_sales_amount', 'net_cogs_amount', 'waste_cost_amount',
        'inventory_value_amount', 'gross_profit_amount', 'known_net_cogs_exact7',
        'known_waste_cost_exact7', 'known_inventory_value_exact7', 'inventory_value_exact7',
        'waste_cost_exact7', 'unit_cost',
    ];

    public const array FIELDS = [
        'orders_count' => 'Số đơn', 'sold_qty' => 'Đã bán sau đảo (kg)', 'gross_sold_qty' => 'Bán gốc (kg)',
        'raw_sales_qty' => 'Bán gốc (kg)', 'void_qty' => 'Đảo bán (kg)',
        'returned_qty' => 'Khách trả (kg)', 'voided_qty' => 'Đảo bán (kg)', 'net_sold_qty' => 'Bán ròng (kg)',
        'raw_sales_amount' => 'Tiền bán gốc (đ)', 'sales_amount' => 'Tiền bán sau đảo (đ)', 'void_amount' => 'Đảo theo giá gốc (đ)', 'return_amount' => 'Giá trị hàng khách trả (đ)',
        'void_effective_amount' => 'Đảo theo giá đã chỉnh (đ)', 'return_sellable_qty' => 'Hàng trả bán lại được (kg)',
        'return_hold_qty' => 'Hàng trả tạm giữ (kg)', 'return_destroy_qty' => 'Hàng trả hỏng (kg)',
        'price_adjustment_amount' => 'Điều chỉnh giá bán (đ)', 'net_sales_amount' => 'Doanh thu ròng (đ)',
        'sellable_qty' => 'Có thể bán (kg)', 'hold_qty' => 'Tạm giữ (kg)', 'transit_qty' => 'Đang vận chuyển (kg)',
        'system_stock_qty' => 'Tổng tồn (kg)', 'unverified_excess_qty' => 'Thừa chờ đối chiếu (kg)',
        'net_cogs_amount' => 'Giá vốn bán ròng (đ)', 'waste_cost_amount' => 'Chi phí hao hụt (đ)',
        'inventory_value_amount' => 'Giá trị tồn (đ)', 'gross_profit_amount' => 'Lãi gộp bán hàng (đ)',
        'missing_lot_count' => 'Số lô thiếu giá', 'missing_sales_qty' => 'Lượng bán thiếu giá (kg)', 'missing_stock_qty' => 'Tồn thiếu giá (kg)',
        'missing_waste_qty' => 'Hao hụt thiếu giá (kg)',
        'known_net_cogs_exact7' => 'Giá vốn đã xác định (đ, trước làm tròn)',
        'known_waste_cost_exact7' => 'Hao hụt đã xác định giá (đ, trước làm tròn)',
        'known_inventory_value_exact7' => 'Tồn đã xác định giá (đ, trước làm tròn)',
        'inventory_value_exact7' => 'Giá trị tồn (đ, trước làm tròn)', 'waste_cost_exact7' => 'Chi phí hao hụt (đ, trước làm tròn)',
        'unit_cost' => 'Giá nhập chọn (đ/kg)', 'cost_version' => 'Phiên giá được chọn',
        'opening_qty' => 'Tồn đầu mốc (kg)', 'closing_qty' => 'Tồn cuối mốc (kg)', 'qty' => 'Số lượng (kg)',
        'net_change_qty' => 'Biến động ròng (kg)', 'opening_posted_qty' => 'Khởi tạo tồn (kg)',
        'supplier_received_qty' => 'Nhập nhà cung cấp (kg)', 'sales_out_qty' => 'Xuất bán (kg)',
        'sale_void_in_qty' => 'Nhận lại do đảo bán (kg)', 'customer_return_in_qty' => 'Khách trả nhập lại (kg)',
        'transfer_return_in_qty' => 'Nhận trả nguồn (kg)', 'additional_transfer_out_qty' => 'Bù xuất bổ sung (kg)',
        'additional_transfer_in_qty' => 'Bù nhận bổ sung (kg)', 'waste_site_qty' => 'Hao hụt tại điểm (kg)',
        'waste_transit_qty' => 'Hao hụt vận chuyển (kg)', 'condition_in_qty' => 'Chuyển vào trạng thái (kg)',
        'condition_out_qty' => 'Chuyển khỏi trạng thái (kg)', 'transit_in_qty' => 'Đưa vào vận chuyển (kg)',
        'transit_out_qty' => 'Đưa khỏi vận chuyển (kg)',
        'receipt_qty' => 'Nhập nhà cung cấp (kg)', 'supplier_receipt_qty' => 'Nhập nhà cung cấp (kg)',
        'opening_balance_qty' => 'Khởi tạo tồn (kg)', 'waste_qty' => 'Hao hụt (kg)', 'transit_waste_qty' => 'Hao hụt vận chuyển (kg)',
        'transfer_in_qty' => 'Nhận điều chuyển (kg)', 'transfer_out_qty' => 'Xuất điều chuyển (kg)',
        'transfer_return_qty' => 'Nhận trả nguồn (kg)', 'count_adjustment_qty' => 'Điều chỉnh kiểm kê (kg)',
        'admin_adjustment_qty' => 'Điều chỉnh tồn quản trị (kg)',
        'count_compensation_qty' => 'Bù điều chỉnh đếm (kg)', 'additional_dispatch_qty' => 'Bù xuất bổ sung (kg)',
        'additional_receipt_qty' => 'Bù nhận bổ sung (kg)', 'condition_change_qty' => 'Đổi trạng thái (kg)',
        'dispatched_qty' => 'Đã xuất (kg)', 'received_qty' => 'Đã nhận (kg)', 'returned_to_source_qty' => 'Đã trả nguồn (kg)',
        'outstanding_qty' => 'Còn vận chuyển (kg)', 'shortage_qty' => 'Thiếu chờ xử lý (kg)', 'excess_qty' => 'Thừa ghi nhận (kg)',
        'planned_qty' => 'Dự kiến chuyển (kg)', 'accepted_qty' => 'Đã nhận điều chuyển (kg)',
        'age_days' => 'Tuổi lô (ngày đủ 24 giờ)',
        'additional_dispatched_qty' => 'Xuất bổ sung (kg)', 'additional_received_qty' => 'Nhận bổ sung (kg)',
        'short_qty' => 'Thiếu chờ xử lý (kg)', 'transfers_count' => 'Số phiếu điều chuyển',
    ];

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function metrics(array $values, ?string $kind = null): array
    {
        $result = [];
        foreach (self::FIELDS as $field => $label) {
            if (array_key_exists($field, $values) && ! is_array($values[$field])) {
                if ($kind === 'transfers' && $field === 'returned_qty') {
                    $label = 'Đã nhận trả nguồn (kg)';
                }
                $value = $values[$field];
                $result[$label] = $value !== null && in_array($field, self::MONEY_FIELDS, true)
                    ? MoneyFormatter::format((string) $value)
                    : $value;
            }
        }

        return $result;
    }
}

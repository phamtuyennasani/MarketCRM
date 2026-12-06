<?php

declare(strict_types=1);

namespace App\Support\Crm;

/** CSV of the displayed snapshot, including its exact site page and product preview. */
final class DashboardCsv
{
    /** @param array<string,mixed> $dashboard */
    public function contents(array $dashboard): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Không thể tạo tệp CSV.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        $write = static function (array $row) use ($stream): void {
            fputcsv($stream, array_map(self::safeCell(...), $row), ',', '"', '');
        };
        $write(['Dashboard toàn chợ', 'Ảnh chụp dữ liệu đang hiển thị']);
        $write(['Thời điểm chốt dữ liệu', $dashboard['as_of']]);
        $write(['Sạp', $dashboard['selected_site']['label'] ?? 'Tất cả sạp trong quyền']);
        $write(['Kỳ kinh doanh', $dashboard['selected_period']['label'] ?? 'Chưa có kỳ phù hợp']);
        $write(['Mã đối chiếu nguồn', $dashboard['source_fingerprint']]);
        $write(['Trạng thái vận hành', 'Hiện tại', $dashboard['operational_as_of']]);
        $write([]);
        $write(['Chỉ số', 'Số tiền (đồng)', 'Số chứng từ']);
        foreach (['net_sales' => ['Doanh thu bán ròng', 'orders_count'], 'checkout_collected' => ['Thực thu ngay khi bán', null],
            'new_debt' => ['Phát sinh nợ mới', 'purchase_count'], 'debt_collected' => ['Thu nợ khách sỉ', 'receipt_count'],
            'return_debt_offset' => ['Cấn nợ do trả hàng', null]] as $key => [$label, $count]) {
            $value = $dashboard['kpis'][$key];
            $write([$label, $value['amount'] ?? 'Không đủ dữ liệu hoặc quyền', $count === null ? '' : ($value[$count] ?? 'Chưa có dữ liệu')]);
        }
        $write([]);
        $write(['Sạp trong quyền: trang', $dashboard['sites']['pagination']['page'], 'Tổng số sạp', $dashboard['sites']['pagination']['total']]);
        $write(['Mã sạp', 'Tên sạp', 'Nhân viên phụ trách', 'Trạng thái ca hiện tại', 'Doanh thu bán ròng (đồng)', 'Thực thu ngay khi bán (đồng)', 'Tồn bán được (kg)']);
        foreach ($dashboard['sites']['data'] as $site) {
            $status = match ($site['shift']['status'] ?? null) {
                'OPEN' => 'Đang bán',
                'COUNTING' => ($site['shift']['stock_count_status'] ?? null) === 'SUBMITTED' ? 'Chờ duyệt kiểm kê' : 'Đang kiểm kê',
                'CLOSED' => 'Đã chốt ca', default => $site['shift_available'] ? 'Chưa mở ca' : 'Không có quyền xem'
            };
            $write([$site['code'], $site['name'], $site['shift']['responsible_user']['name'] ?? '', $status,
                $site['net_sales_amount'] ?? 'Chưa có dữ liệu', $site['checkout_collected_amount'] ?? 'Chưa có dữ liệu', $site['sellable_qty'] ?? 'Chưa có dữ liệu']);
        }
        $write([]);
        $write(['Cảnh báo', 'Số lượng', 'Chi tiết']);
        $alerts = $dashboard['alerts'];
        $codes = implode(', ', $alerts['pending_costs']['overdue_lot_codes']);
        $more = $alerts['pending_costs']['overdue_more_count'] ?? 0;
        $write(['Lô thiếu giá', $alerts['pending_costs']['count'], 'Quá hạn: '.($alerts['pending_costs']['overdue_count'] ?? 'Chưa có dữ liệu')
            .($codes === '' ? '' : ' ('.$codes.($more > 0 ? '; và '.$more.' lô khác' : '').')')]);
        $review = $alerts['pending_reviews']['preview'];
        $reviewDetail = $review === null ? '' : '; '.$review['site_name'].($review['variance_qty'] === null ? '' : ' (Lệch '.$review['variance_qty'].' kg '.$review['product_name'].')');
        $write(['Biên bản chờ duyệt hiện tại', $alerts['pending_reviews']['count'], 'Kiểm kho: '.($alerts['pending_reviews']['stock_count'] ?? 'Chưa có dữ liệu')
            .'; kiểm quỹ: '.($alerts['pending_reviews']['cash_count'] ?? 'Chưa có dữ liệu').$reviewDetail]);
        $write(['Hàng tạm giữ (kg)', $alerts['held_stock']['qty'], 'Số lô: '.($alerts['held_stock']['lot_count'] ?? 'Chưa có dữ liệu')
            .'; sạp: '.implode(', ', $alerts['held_stock']['site_names']).'; tổng số sạp giữ hàng: '.($alerts['held_stock']['site_count'] ?? 'Chưa có dữ liệu')]);
        $refund = $alerts['refund_outstanding']['preview'];
        $refundDetail = $refund === null ? '' : '; '.($refund['customer_name'] ?? 'Khoản hoàn').' · Phải hoàn '.$refund['obligation_amount']
            .'đ, đã chi '.$refund['paid_amount'].'đ, còn '.$refund['remaining_amount'].'đ';
        $write(['Tiền còn phải hoàn (đồng)', $alerts['refund_outstanding']['amount'], 'Số nghĩa vụ: '.($alerts['refund_outstanding']['count'] ?? 'Chưa có dữ liệu').$refundDetail]);
        $write([]);
        $write(['Mặt hàng xem nhanh (tối đa 4)', 'Đã bán ròng (kg)', 'Tồn tại sạp (kg)']);
        foreach ($dashboard['products']['items'] as $product) {
            $write([$product['name'], $product['sold_qty'], $product['stock_qty']]);
        }
        $write(['Tổng toàn bộ mặt hàng trong quyền', $dashboard['products']['totals']['sold_qty'], $dashboard['products']['totals']['stock_qty']]);
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? '' : $contents;
    }

    private static function safeCell(mixed $value): string
    {
        $text = $value === null ? 'Chưa có dữ liệu' : (string) $value;

        return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
    }
}

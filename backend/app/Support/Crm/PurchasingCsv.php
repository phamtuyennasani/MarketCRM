<?php

declare(strict_types=1);

namespace App\Support\Crm;

/** The visible four-row page and the complete filtered KPI scope, without persisting an export. */
final class PurchasingCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Không thể tạo tệp CSV.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        $write = static fn (array $row) => fputcsv($stream, array_map(self::safeCell(...), $row), ',', '"', '', "\r\n");
        $write(['Kế hoạch & Danh sách phiếu nhập', 'Trạng thái hiện tại']);
        $write(['Thời điểm đọc', $data['captured_at']]);
        $write(['Sạp', $data['selected_site']['label'] ?? 'Tất cả sạp trong quyền']);
        $write(['Tìm kiếm', $data['filters']['search'], 'Trạng thái lọc', $data['filters']['status']]);
        $write(['Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write([]);
        $write(['Chỉ số toàn bộ kết quả lọc', 'Số chứng từ', 'Khối lượng (kg)']);
        $summary = $data['summary'];
        $write(['Phiếu nháp', $summary['drafts']['count'], '']);
        $write(['Chờ sạp nhận', $summary['waiting']['count'], $summary['waiting']['planned_qty']]);
        $write(['Lần thực nhập đã xác nhận', $summary['confirmed']['count'], '']);
        $write(['Nhân viên nhận tại sạp', $summary['confirmed']['field_count'], '']);
        $write(['Admin nhập trực tiếp', $summary['confirmed']['office_direct_count'], '']);
        $write(['Admin nhận theo kế hoạch', $summary['confirmed']['office_plan_count'], '']);
        $write(['Nhận thiếu còn mở', $summary['shortages']['count'], $summary['shortages']['remaining_qty']]);
        if ($summary['shortages']['preview'] !== null) {
            $write(['Phiếu thiếu cũ nhất', $summary['shortages']['preview']['code'], $summary['shortages']['preview']['remaining_qty']]);
        }
        $write([]);
        $pagination = $data['records']['pagination'];
        $write(['Trang hiển thị', $pagination['page'], 'Tổng chứng từ trong bộ lọc', $pagination['total']]);
        $write(['Loại nguồn', 'Mã phiếu', 'Mã giao hàng', 'Nhà cung cấp', 'Sạp nhận', 'Ngày dự kiến', 'Khối lượng dự kiến (kg)',
            'Đã nhận (kg)', 'Còn thiếu (kg)', 'Trạng thái']);
        foreach ($data['records']['data'] as $row) {
            $write([$row['kind'] === 'DIRECT_RECEIPT' ? 'Admin nhập trực tiếp' : 'Kế hoạch nhập', $row['code'], implode(', ', $row['delivery_refs']),
                $row['supplier_available'] ? ($row['supplier']['name'] ?? '') : 'Không có quyền xem', $row['site']['name'],
                $row['expected_date'] ?? '', $row['planned_qty'] ?? '', $row['received_qty'], $row['remaining_qty'], $row['label']]);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? '' : $contents;
    }

    private static function safeCell(mixed $value): string
    {
        $text = $value === null ? 'Không đủ dữ liệu hoặc quyền' : (string) $value;

        return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
    }
}

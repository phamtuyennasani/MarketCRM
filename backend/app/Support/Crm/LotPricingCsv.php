<?php

declare(strict_types=1);

namespace App\Support\Crm;

/** CSV contains the full filtered priced-lot list from one snapshot; it does not export history. */
final class LotPricingCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Không thể tạo tệp CSV giá lô.');
        }
        fwrite($stream, "\xEF\xBB\xBF");
        $write = static fn (array $cells) => fputcsv($stream, array_map(self::safeCell(...), $cells), ',', '"', '', "\r\n");
        $write(['Giá vốn & Giá bán dự kiến theo lô', 'Trạng thái hiện tại']);
        $write(['Thời điểm đọc', $data['captured_at'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Sạp', $data['selected_site']['label'] ?? 'Tất cả sạp trong quyền', 'Nhà cung cấp', $data['selected_supplier']['label'] ?? 'Tất cả trong quyền']);
        $write(['Bộ lọc', $data['filters']['status'], 'Gồm lô hết tồn', $data['filters']['include_sold_out'] ? 'Có' : 'Không']);
        $write(['Tổng số lô theo sạp/NCC/tồn, không giới hạn tab', $data['summary']['all_count']]);
        $write(['Lô chưa đủ giá', $data['summary']['pending_count'], 'Lô thiếu giá vốn quá hạn', $data['summary']['overdue_count']]);
        $write([]);
        $write(['Toàn bộ lô trong tab', $data['rows']['pagination']['total']]);
        $write(['Mã lô', 'Sản phẩm', 'Sạp', 'Nhà cung cấp', 'Đã nhập (kg)', 'Còn tồn (kg)', 'Giá vốn (đ/kg)', 'Giá bán dự kiến (đ/kg)', 'Trạng thái giá vốn', 'Tính lại giá trị', 'Phiên bản lô']);
        foreach ($data['_export_rows'] ?? $data['rows']['data'] as $row) {
            $cost = $row['cost_available'] ? ($row['unit_cost'] ?? 'Chưa có giá vốn') : 'Chưa đủ bằng chứng';
            $sale = $row['sale_price']['available'] ? ($row['sale_price']['current']['suggested_price'] ?? 'Chưa có giá bán dự kiến')
                : ($row['requires_site'] ? 'Chọn sạp để xem' : 'Chưa đủ bằng chứng');
            $write([$row['lot_code'], $row['product']['name'], implode(', ', array_column($row['sites'], 'name')),
                $row['supplier_available'] ? ($row['supplier']['name'] ?? '') : 'Không có quyền xem',
                $row['stock_available'] ? $row['received_qty'] : null, $row['stock_available'] ? $row['stock_qty'] : null,
                $cost, $sale, $row['cost_available'] ? ($row['cost_status'] === 'KNOWN' ? 'Đã chốt' : 'Chưa chốt') : 'Chưa đủ bằng chứng',
                match ($row['valuation_status']) {
                    'PENDING' => 'Đang chờ cập nhật', 'RUNNING' => 'Đang cập nhật', 'COMPLETED' => 'Đã cập nhật', 'FAILED' => 'Cập nhật thất bại', default => 'Chưa có dữ liệu'
                }, $row['version']]);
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

<?php

declare(strict_types=1);

namespace App\Support\Crm;

/** Full filtered catalog, with separately labelled whole-catalog KPI and quantity basis. */
final class ProductCatalogCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Không thể tạo tệp CSV sản phẩm.');
        }
        if (fwrite($stream, "\xEF\xBB\xBF") !== 3) {
            throw new \RuntimeException('Không thể ghi tệp CSV sản phẩm.');
        }
        $write = static function (array $cells) use ($stream): void {
            if (fputcsv($stream, array_map(self::safeCell(...), $cells), ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Không thể ghi đầy đủ tệp CSV sản phẩm.');
            }
        };
        $write(['Quản lý sản phẩm']);
        $write(['Thời điểm đọc', $data['as_of'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Phạm vi sản lượng', $data['scope']['label']]);
        foreach (['received' => 'Cách tính đã nhập', 'sold' => 'Cách tính đã bán', 'waste' => 'Cách tính hao hụt', 'rate' => 'Cách tính tỷ lệ hao hụt'] as $key => $label) {
            $write([$label, $data['semantics'][$key]]);
        }
        $write([]);
        $write(['Tổng hợp toàn danh mục, không theo bộ lọc bảng']);
        $write(['Mặt hàng đang bán', $data['summary']['active_products']['count']]);
        $write(['Tổng đã nhập (kg)', $data['summary']['received']['qty']]);
        $write(['Tổng đã bán (kg)', $data['summary']['sold']['qty']]);
        $write(['Tổng hao hụt (kg)', $data['summary']['waste']['qty']]);
        $write(['Tỷ lệ hao hụt (%)', $data['summary']['waste']['rate_pct']]);
        $write([]);
        $write(['Danh sách theo bộ lọc', 'Tìm kiếm', $data['filters']['search'], 'Trạng thái', match ($data['filters']['active']) {
            '1' => 'Đang bán', '0' => 'Tạm ngưng', default => 'Tất cả trạng thái',
        }]);
        $write(['Tổng số sản phẩm trong bộ lọc', $data['products']['pagination']['total']]);
        $write(['Mã sản phẩm', 'Sản phẩm', 'Tổng đã nhập (kg)', 'Tổng đã bán (kg)', 'Tổng hao hụt (kg)', 'Trạng thái']);
        foreach ($data['_export_rows'] ?? $data['products']['rows'] as $row) {
            $write([$row['code'], $row['name'], $row['received_qty'], $row['sold_qty'], $row['waste_qty'], $row['is_active'] ? 'Đang bán' : 'Tạm ngưng']);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        if ($contents === false) {
            throw new \RuntimeException('Không thể đọc tệp CSV sản phẩm.');
        }

        return $contents;
    }

    private static function safeCell(mixed $value): string
    {
        $text = $value === null ? 'Không đủ dữ liệu hoặc quyền' : (string) $value;

        return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
    }
}

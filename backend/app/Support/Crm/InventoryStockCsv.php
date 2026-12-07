<?php

declare(strict_types=1);

namespace App\Support\Crm;

final class InventoryStockCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false || fwrite($stream, "\xEF\xBB\xBF") !== 3) {
            throw new \RuntimeException('Không thể tạo CSV tồn kho.');
        }
        $write = static function (array $cells) use ($stream): void {
            if (fputcsv($stream, array_map(self::safeCell(...), $cells), ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Không thể ghi đầy đủ CSV tồn kho.');
            }
        };
        $write(['Tồn kho toàn chợ theo Sạp & Lô FIFO']);
        $write(['Thời điểm đọc', $data['as_of'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Phạm vi', $data['scope']['label']]);
        $write(['Sản phẩm', $data['scope']['selected_product']['label'] ?? 'Tất cả sản phẩm trong quyền']);
        $write(['Sạp', $data['scope']['selected_site']['label'] ?? 'Tất cả sạp trong quyền']);
        foreach ($data['semantics'] as $key => $value) {
            $write(['Cách tính '.$key, $value]);
        }
        $write([]);
        $write(['Tổng trên mọi dòng khớp bộ lọc, độc lập trang và dòng chi tiết']);
        $write(['Tổng tồn (kg)', $data['summary']['qty']]);
        $write(['SELLABLE (kg)', $data['summary']['sellable_qty']]);
        $write(['HOLD (kg)', $data['summary']['hold_qty']]);
        $write(['Số lô độc lập theo sạp', $data['summary']['lot_count']]);
        $write(['Số lô có HOLD', $data['summary']['hold_lot_count']]);
        $write([]);
        $write(['Mã sản phẩm', 'Sản phẩm', 'Sạp', 'Số lô tồn', 'SELLABLE (kg)', 'HOLD (kg)', 'Tổng tồn tại sạp (kg)']);
        foreach ($data['_export_rows'] ?? $data['stocks']['rows'] as $row) {
            $write([$row['product']['code'], $row['product']['name'], $row['site']['name'], $row['lot_count'],
                $row['sellable_qty'], $row['hold_qty'], $row['qty']]);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false) {
            throw new \RuntimeException('Không thể đọc CSV tồn kho.');
        }

        return $contents;
    }

    private static function safeCell(mixed $value): string
    {
        $text = $value === null ? 'Không đủ dữ liệu hoặc quyền' : (string) $value;

        return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Crm;

final class StockAdjustmentHistoryCsv
{
    /** All lines of every matched document; pagination never truncates exports.
     * @param  array<string,mixed>  $data
     */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false || fwrite($stream, "\xEF\xBB\xBF") !== 3) {
            throw new \RuntimeException('Không thể tạo CSV lịch sử điều chỉnh.');
        }
        $write = static function (array $cells) use ($stream): void {
            $safe = array_map(static function (mixed $value): string {
                $text = $value === null ? '' : (string) $value;

                return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
            }, $cells);
            if (fputcsv($stream, $safe, ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Không thể ghi đầy đủ CSV lịch sử điều chỉnh.');
            }
        };
        $write(['Lịch sử điều chỉnh tồn kho']);
        $write(['Thời điểm đọc', $data['as_of'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Phạm vi', $data['scope']['label'], 'Loại', $data['filters']['kind']]);
        $write(['Mỗi dòng là một phân bổ lô/tình trạng của chứng từ; không cộng các tồn trước/sau qua nhiều thời điểm.']);
        $write([]);
        $write(['ID phiếu', 'Mã phiếu', 'Mã sạp', 'Sạp', 'Thời điểm ghi sổ', 'Người lập', 'Tên đăng nhập',
            'Trạng thái', 'Version phiếu', 'Phiếu tham chiếu', 'Mã lý do', 'Lý do', 'Lý do chứng từ', 'Ghi chú chứng từ',
            'Dòng', 'Mã sản phẩm', 'Sản phẩm', 'Mã lô', 'Tình trạng', 'Tồn trước (kg)', 'Chênh lệch (kg)',
            'Tồn sau (kg)', 'Version số dư trước', 'Căn cứ nguồn', 'Ghi chú dòng', 'ID sự kiện kho']);
        foreach ($data['_export_documents'] as $doc) {
            foreach ($doc['lines'] as $line) {
                $write([$doc['id'], $doc['code'], $doc['site']['code'], $doc['site']['name'], $doc['posted_at'],
                    $doc['posted_by']['name'], $doc['posted_by']['username'], $doc['status'], $doc['version'],
                    $doc['reference']['code'] ?? $doc['reference_adjustment_id'], $doc['reason']['code'] ?? null,
                    $doc['reason']['name'] ?? null, $doc['reason_text'], $doc['notes'], $line['line_no'],
                    $line['product']['code'], $line['product']['name'], $line['lot_code'], $line['condition'],
                    $line['qty_before'], $line['qty_delta'], $line['qty_after'], $line['lot_balance_version_before'],
                    $line['source_basis'], $line['notes'], $doc['stock_event_id']]);
            }
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false) {
            throw new \RuntimeException('Không thể đọc CSV lịch sử điều chỉnh.');
        }

        return $contents;
    }
}

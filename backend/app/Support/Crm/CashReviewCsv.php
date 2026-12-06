<?php

declare(strict_types=1);

namespace App\Support\Crm;

final class CashReviewCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false || fwrite($stream, "\xEF\xBB\xBF") !== 3) {
            throw new \RuntimeException('Không thể tạo CSV đối soát quỹ.');
        }
        $write = static function (array $cells) use ($stream): void {
            if (fputcsv($stream, array_map(self::safeCell(...), $cells), ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Không thể ghi đầy đủ CSV đối soát quỹ.');
            }
        };
        $write(['Đối soát quỹ & Tra cứu phiếu thu']);
        $write(['Thời điểm đọc', $data['as_of'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Phạm vi phiếu', $data['scope']['payments_label']]);
        $write(['Phạm vi queue hiện tại', $data['scope']['queue_label']]);
        $write(['Kỳ phiếu và chỉ số tiền', $data['period']['available'] ? ($data['period']['code'].' · '.$data['period']['label']) : 'Chưa có kỳ ACTIVE hợp lệ trong phạm vi']);
        foreach ($data['semantics'] as $key => $value) {
            $write(['Cách tính '.$key, $value]);
        }
        $write([]);
        $write(['Chỉ số toàn phạm vi trong quyền, không theo loại phiếu/trang']);
        foreach (['current_sale' => 'Thực thu bán hàng', 'debt_collected' => 'Thu nợ khách sỉ', 'refund_paid' => 'Đã thực chi hoàn trả hàng'] as $key => $label) {
            $write([$label, $data['summary'][$key]['amount'], $data['summary'][$key]['caption']]);
        }
        $write(['Còn phải hoàn trả hàng ở mọi kỳ', $data['summary']['refund_paid']['remaining_amount']]);
        $write(['Kiểm quỹ chờ duyệt', $data['queue']['counts']['available'] ? $data['queue']['counts']['total'] : null]);
        $write(['Phiếu nộp đúng người nhận đang chờ', $data['queue']['remittances']['available'] ? $data['queue']['remittances']['total'] : null]);
        $write([]);
        $write(['Danh sách theo bộ lọc loại phiếu', $data['filters']['kind'], 'Tổng số dòng', $data['receipts']['pagination']['total']]);
        $write(['Mã phiếu', 'Thời điểm', 'Loại phiếu', 'Nội dung', 'Người lập', 'Sạp', 'Số tiền']);
        foreach ($data['_export_rows'] ?? $data['receipts']['rows'] as $row) {
            $write([$row['code'], $row['occurred_at'], match ($row['kind']) {
                'sale' => 'Thu bán hàng', 'debt' => 'Thu nợ khách sỉ', 'refund' => 'Chi hoàn trả hàng',
                default => throw new \UnexpectedValueException('Loại phiếu xuất CSV không hợp lệ.'),
            }, $row['content'], $row['creator']['name'] ?? 'Chưa có thông tin được phép hiển thị', $row['site']['name'], $row['signed_amount']]);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false) {
            throw new \RuntimeException('Không thể đọc CSV đối soát quỹ.');
        }

        return $contents;
    }

    private static function safeCell(mixed $value): string
    {
        $text = $value === null ? 'Không đủ dữ liệu hoặc quyền' : (string) $value;

        return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
    }
}

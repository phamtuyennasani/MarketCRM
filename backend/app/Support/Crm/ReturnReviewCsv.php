<?php

declare(strict_types=1);

namespace App\Support\Crm;

/** Typed rows prevent repeated historical R/D/C/F values being summed with line/payout facts. */
final class ReturnReviewCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false || fwrite($stream, "\xEF\xBB\xBF") !== 3) {
            throw new \RuntimeException('Không thể tạo CSV trả hàng.');
        }
        $write = static function (array $cells) use ($stream): void {
            $safe = array_map(static function (mixed $value): string {
                $text = $value === null ? '' : (string) $value;

                return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
            }, $cells);
            if (fputcsv($stream, $safe, ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Không thể ghi đầy đủ CSV trả hàng.');
            }
        };
        $write(['Trả hàng, Cấn nợ & Đối soát hủy đơn']);
        $write(['Thời điểm đọc', $data['as_of'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Phạm vi', $data['scope']['label'], 'Nhóm', $data['filters']['group']]);
        $write(['CASE: một hồ sơ; LINE: một dòng hàng; PAYOUT: một lần thực chi. R/D/C/F chỉ nằm ở dòng CASE. Ô trống là chưa có dữ kiện hoặc quyền. Không cộng nợ lịch sử qua các hồ sơ thành nợ hiện tại.']);
        $write([]);
        $write(['Loại dòng', 'ID hồ sơ', 'Loại hồ sơ', 'Mã hồ sơ', 'Mã sạp', 'Sạp', 'Thời điểm hồ sơ', 'Chính sách', 'Khách hàng', 'Mã đơn gốc',
            'Giá trị trả R (đ)', 'Nợ trước D (đ)', 'Cấn nợ C (đ)', 'Phải hoàn F (đ)', 'Nợ sau (đ)', 'Đã thực chi (đ)', 'Còn phải hoàn (đ)', 'Trạng thái hiện tại',
            'Dòng hàng', 'Sản phẩm', 'Mã lô', 'Số lượng (kg)', 'Xử lý hàng', 'Tình trạng hàng', 'Giá trị dòng trả (đ)',
            'Mã phiếu chi', 'Người chi', 'Thời điểm chi', 'Phương thức', 'Số thực chi (đ)', 'Căn cứ giao', 'Lý do chưa giao đủ', 'Ghi chú']);
        foreach ($data['_export_cases'] as $case) {
            $identity = [$case['id'], $case['kind'], $case['code'], $case['site']['code'], $case['site']['name'], $case['occurred_at'],
                $case['policy'], $case['customer']['name'] ?? null, $case['sale']['code'] ?? null];
            $financial = $case['financial'];
            $notes = [];
            foreach (['reason' => 'Lý do chứng từ', 'notes' => 'Ghi chú chứng từ'] as $field => $label) {
                $text = $case['source'][$field] ?? null;
                if (is_string($text) && $text !== '') {
                    $notes[] = $label.': '.$text;
                }
            }
            foreach (['reason' => 'Lý do tài chính', 'evidence_note' => 'Căn cứ tài chính', 'legacy_evidence_note' => 'Căn cứ hồ sơ cũ'] as $field => $label) {
                $text = $financial[$field] ?? null;
                if (is_string($text) && $text !== '') {
                    $notes[] = $label.': '.$text;
                }
            }
            $write(['CASE', ...$identity, $case['return_value'] ?? $financial['R'] ?? null, $financial['D'] ?? null,
                $financial['C'] ?? null, $financial['F'] ?? null, $financial['debt_after'] ?? null, $financial['paid'] ?? null,
                $financial['remaining'] ?? null, $financial['effective_status'] ?? null, ...array_fill(0, 14, null),
                implode("\n", $notes)]);
            foreach ($case['lines'] as $line) {
                $write(['LINE', ...$identity, ...array_fill(0, 8, null), $line['line_no'], $line['product']['name'], $line['lot_code'],
                    $line['qty'], $line['disposition'], $line['condition'], $line['effective_return_amount'], ...array_fill(0, 7, null), $line['notes'] ?? null]);
            }
            foreach ($case['payouts'] as $payout) {
                $write(['PAYOUT', ...$identity, ...array_fill(0, 15, null), $payout['code'], $payout['cashier']['name'] ?? null,
                    $payout['paid_at'], $payout['method'], $payout['amount'], $payout['delivery_reference'], $payout['remainder_reason'], null]);
            }
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false) {
            throw new \RuntimeException('Không thể đọc CSV trả hàng.');
        }

        return $contents;
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Crm;

/** Whole filtered wholesale catalog; financial unknowns remain explicit, never numeric zero. */
final class CustomerDebtCsv
{
    /** @param array<string,mixed> $data */
    public function contents(array $data): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false || fwrite($stream, "\xEF\xBB\xBF") !== 3) {
            throw new \RuntimeException('Không thể tạo tệp CSV công nợ.');
        }
        $write = static function (array $cells) use ($stream): void {
            if (fputcsv($stream, array_map(self::safeCell(...), $cells), ',', '"', '', "\r\n") === false) {
                throw new \RuntimeException('Không thể ghi đầy đủ tệp CSV công nợ.');
            }
        };
        $write(['Khách sỉ & Công nợ theo Sạp']);
        $write(['Thời điểm đọc', $data['as_of'], 'Mã đối chiếu nguồn', $data['source_fingerprint']]);
        $write(['Phạm vi', $data['scope']['label']]);
        $write(['Kỳ phát sinh', $data['period']['available'] ? ($data['period']['code'].' · '.$data['period']['label']) : 'Chưa xác định duy nhất kỳ ACTIVE trong phạm vi']);
        foreach ($data['semantics'] as $key => $value) {
            $write(['Cách tính '.$key, $value]);
        }
        $write([]);
        $write(['Tổng hợp toàn danh mục khách sỉ trong phạm vi, không theo tìm kiếm']);
        foreach (['current_debt' => 'Tổng dư nợ', 'deferred_purchases' => 'Phát sinh mua thiếu', 'repayment_and_returns' => 'Thu nợ & Cấn trừ trả'] as $key => $label) {
            $write([$label, $data['summary'][$key]['amount'], $data['summary'][$key]['caption']]);
        }
        $write(['Cảnh báo sát hạn mức', 'Chưa có nguồn hạn mức tín dụng']);
        $write([]);
        $write(['Danh sách theo bộ lọc', 'Tìm kiếm', $data['filters']['search']]);
        $write(['Tổng số khách sỉ trong bộ lọc', $data['customers']['pagination']['total']]);
        $write(['Mã khách', 'Khách sỉ', 'SĐT', 'Sạp trong phạm vi', 'Số dư hiện tại', 'Hạn mức', 'Trạng thái tài chính']);
        foreach ($data['_export_rows'] ?? $data['customers']['rows'] as $row) {
            $write([$row['code'], $row['name'], $row['phone'] ?? '', implode(' · ', $row['site_labels']), $row['current_debt'],
                'Chưa có nguồn hạn mức tín dụng', $row['debt_available'] ? 'Đã xác minh trong phạm vi' : 'Chưa đủ dữ liệu hoặc quyền trong phạm vi']);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false) {
            throw new \RuntimeException('Không thể đọc tệp CSV công nợ.');
        }

        return $contents;
    }

    private static function safeCell(mixed $value): string
    {
        $text = $value === null ? 'Không đủ dữ liệu hoặc quyền' : (string) $value;

        return preg_match('/\A[\s\x00-\x1F]*[=+\-@]/u', $text) === 1 || preg_match('/\A[\t\r\n]/', $text) === 1 ? "'".$text : $text;
    }
}

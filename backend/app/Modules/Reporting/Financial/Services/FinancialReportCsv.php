<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Support\Errors\DomainError;
use RuntimeException;

/** Public captured facts only; text is never promoted to a formula by CSV quoting alone. */
final class FinancialReportCsv
{
    public const int MAX_ROWS = 20000;

    public const int MAX_BYTES = 5 * 1024 * 1024;

    /** @param array<string,mixed> $report */
    public function encode(array $report): string
    {
        if (count($report['rows']) > self::MAX_ROWS) {
            throw $this->limit();
        }
        $report = $this->ordered($report);
        $stream = fopen('php://temp/maxmemory:1048576', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Cannot prepare financial CSV.');
        }
        try {
            fwrite($stream, "\xEF\xBB\xBF");
            $write = function (array $cells) use ($stream): void {
                if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
                    throw new RuntimeException('Cannot write financial CSV.');
                }
                if (ftell($stream) > self::MAX_BYTES) {
                    throw $this->limit();
                }
            };
            $write([$this->text('MarketCRM'), $this->text(FinancialReportKinds::LABELS[$report['kind']])]);
            foreach (['mode', 'as_of', 'data_as_of', 'source_fingerprint'] as $key) {
                $write([$key, $this->text($report[$key])]);
            }
            $write(['filters', $this->text(json_encode($report['filters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))]);
            $write(['summary', 'value']);
            foreach ($this->flatten($report['summary']) as $key => $value) {
                $write([$this->text($key), $this->cell($key, $value)]);
            }
            $write([]);
            $rows = array_map(fn (array $row): array => $this->flatten($row), $report['rows']);
            $columns = [];
            foreach ($rows as $row) {
                foreach (array_keys($row) as $key) {
                    $columns[$key] = true;
                }
            }
            $columns = array_keys($columns);
            $write(array_map($this->text(...), $columns));
            foreach ($rows as $row) {
                $write(array_map(fn (string $key): string => $this->cell($key, $row[$key] ?? null), $columns));
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new RuntimeException('Cannot read financial CSV.');
            }

            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /** @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    private function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];
        foreach ($values as $key => $value) {
            $path = $prefix.$key;
            if (is_array($value) && ! array_is_list($value)) {
                $flat += $this->flatten($value, $path.'.');
            } else {
                $flat[$path] = is_array($value)
                    ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $value;
            }
        }

        return $flat;
    }

    /** MySQL may reorder JSON object keys; the persisted snapshot must reproduce identical CSV bytes.
     * @param  array<array-key,mixed>  $values
     * @return array<array-key,mixed>
     */
    private function ordered(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values, SORT_STRING);
        }
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->ordered($value);
            }
        }

        return $values;
    }

    private function cell(string $path, mixed $value): string
    {
        if ($value === null) {
            return 'Chưa xác định';
        }
        if (is_bool($value)) {
            return $value ? 'Có' : 'Không';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (! is_string($value)) {
            throw $this->invalid();
        }
        $leaf = substr($path, (strrpos($path, '.') ?: -1) + 1);
        $numeric = in_array($leaf, ['amount', 'amount_sent', 'amount_tendered', 'return_value'], true)
            || preg_match('/(?:_amount|_delta|_qty|_count)\z/D', $leaf) === 1;
        if ($numeric) {
            if (preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?\z/D', $value) !== 1) {
                throw $this->invalid();
            }

            return $value;
        }

        return $this->text($value);
    }

    private function text(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            throw $this->invalid();
        }
        // Preserve a text code such as 000123 as text too. Numeric report fields
        // take the distinct canonical numeric path above, including signed VND.
        if (preg_match('/\A[\p{Z}\p{C}\s]*[=+\-@]/u', $value) === 1
            || preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/D', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    private function limit(): DomainError
    {
        return new DomainError('FINANCIAL_REPORT_EXPORT_LIMIT', 'Bản CSV vượt 20.000 dòng hoặc 5 MiB. Hãy chọn phạm vi hẹp hơn.', 422);
    }

    private function invalid(): DomainError
    {
        return new DomainError('FINANCIAL_REPORT_EXPORT_INVALID_DATA', 'Dữ liệu báo cáo không có kiểu hoặc định dạng chuẩn để xuất CSV.', 409);
    }
}

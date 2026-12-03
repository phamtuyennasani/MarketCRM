<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Reporting;

use App\Modules\Reporting\Financial\Services\FinancialReportCsv;
use App\Support\Errors\DomainError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    public function test_csv_preserves_unicode_quotes_newlines_and_exact_wide_signed_numbers(): void
    {
        $csv = (new FinancialReportCsv)->encode($this->report([['customer_name' => 'Khách, "Việt"'."\nDòng hai", 'customer_code' => '000123',
            'closing_amount' => '99999999999999999999', 'movement_amount' => '-10000', 'sold_qty' => '0.125', 'unknown_amount' => null]]));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = $this->parse($csv);
        $this->assertSame(['closing_amount' => '99999999999999999999', 'customer_code' => "'000123", 'customer_name' => 'Khách, "Việt"'."\nDòng hai",
            'movement_amount' => '-10000', 'sold_qty' => '0.125', 'unknown_amount' => 'Chưa xác định'], array_combine($lines[count($lines) - 2], $lines[count($lines) - 1]));
        $this->assertStringContainsString("\r\n", $csv);
        $this->assertStringNotContainsString('9.999999', $csv);
    }

    /** @return array<string,array{string}> */
    public static function formulas(): array
    {
        return ['formula' => ['=1+2'], 'plus' => ['+SUM(A1)'], 'minus text' => ['-10000'], 'at' => ['@SUM(A1)'],
            'tab' => ["\t=1"], 'space' => ['  +1'], 'crlf' => ["\r\n@SUM(A1)"], 'bom' => ["\u{FEFF}=1"], 'control' => ["\x01=1"]];
    }

    #[DataProvider('formulas')]
    public function test_untrusted_text_never_becomes_a_formula_even_after_control_or_space_prefix(string $value): void
    {
        $lines = $this->parse((new FinancialReportCsv)->encode($this->report([['customer_name' => $value]])));
        $this->assertSame(["'".$value], $lines[count($lines) - 1]);
    }

    /** @return array<string,array{mixed}> */
    public static function invalidNumbers(): array
    {
        return ['float' => [0.1], 'exponent' => ['1e9'], 'formula' => ['=100'], 'grouping' => ['1,000'], 'leading zero' => ['01'], 'invalid UTF8' => ["\xFF"]];
    }

    #[DataProvider('invalidNumbers')]
    public function test_invalid_numeric_or_encoding_data_is_rejected(mixed $value): void
    {
        $this->expectException(DomainError::class);
        (new FinancialReportCsv)->encode($this->report([['closing_amount' => $value]]));
    }

    public function test_exact_row_limit_is_accepted_and_one_extra_row_is_rejected(): void
    {
        $csv = new FinancialReportCsv;
        $this->assertNotEmpty($csv->encode($this->report(array_fill(0, 20000, ['amount' => '0']))));
        try {
            $csv->encode($this->report(array_fill(0, 20001, ['amount' => '0'])));
            $this->fail('The row limit must be enforced before serialization.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_REPORT_EXPORT_LIMIT', $error->errorCode);
        }
    }

    public function test_encoded_byte_limit_includes_quoted_text_and_metadata(): void
    {
        try {
            (new FinancialReportCsv)->encode($this->report([['customer_name' => str_repeat('"', 3 * 1024 * 1024)]]));
            $this->fail('Quoting doubles the text beyond five MiB.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_REPORT_EXPORT_LIMIT', $error->errorCode);
        }
    }

    public function test_json_object_key_reordering_does_not_change_the_captured_csv_bytes(): void
    {
        $a = $this->report([['customer_name' => 'Khách', 'amount' => '50', 'entries' => [['code' => 'ABC', 'amount' => '50']]]]);
        $b = $this->report([['entries' => [['amount' => '50', 'code' => 'ABC']], 'amount' => '50', 'customer_name' => 'Khách']]);
        $this->assertSame((new FinancialReportCsv)->encode($a), (new FinancialReportCsv)->encode($b));
    }

    /** @param list<array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private function report(array $rows): array
    {
        return ['kind' => 'pay_receivables', 'mode' => 'EFFECTIVE', 'as_of' => '2026-12-03T00:00:00.000000Z',
            'data_as_of' => '2026-12-03T00:00:00.000001Z', 'source_fingerprint' => str_repeat('a', 64),
            'filters' => ['mode' => 'EFFECTIVE'], 'summary' => ['closing_amount' => '0'], 'rows' => $rows];
    }

    /** @return list<list<string|null>> */
    private function parse(string $csv): array
    {
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            $this->fail('Cannot create test parser.');
        }
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }
}

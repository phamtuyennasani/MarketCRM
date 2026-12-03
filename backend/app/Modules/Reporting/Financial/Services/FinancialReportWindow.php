<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

/** Internal selection only. The caller owns the one report snapshot and normalized ACL scope. */
final class FinancialReportWindow
{
    /** @var array<string,string> */
    private array $periodDates;

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $periodIds
     */
    public function __construct(public readonly Connection $db, public readonly array $filters, public readonly ?array $periodIds)
    {
        if ($db->getName() !== 'mysql_report' || $db->transactionLevel() < 1) {
            throw new DomainError('FINANCIAL_REPORT_SNAPSHOT_REQUIRED', 'Báo cáo cần một snapshot đọc chung.', 409);
        }
        $this->periodDates = $db->table('business_periods')->pluck('start_date', 'id')->all();
    }

    public static function instant(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function add(string $a, string $b): string
    {
        return (string) BigInteger::of($a)->plus($b);
    }

    public static function id(mixed $value): string
    {
        self::check(is_string($value) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) === 1);
        if (! is_string($value)) {
            throw new \LogicException('Identity checked above.');
        }

        return $value;
    }

    public function visible(string $time): bool
    {
        return self::instant($time) <= self::instant($this->filters['as_of']);
    }

    public function contains(?string $period, string $time): bool
    {
        $at = self::instant($time);

        return $this->visible($time) && ($this->periodIds === null || in_array($period, $this->periodIds, true))
            && (! isset($this->filters['from_at']) || $at >= self::instant($this->filters['from_at']))
            && (! isset($this->filters['to_at']) || $at < self::instant($this->filters['to_at']));
    }

    public function before(?string $period, string $time): bool
    {
        if (! $this->visible($time)) {
            return false;
        }
        if (isset($this->filters['from_at'])) {
            return self::instant($time) < self::instant($this->filters['from_at']);
        }
        if ($this->periodIds === null || $this->periodIds === []) {
            return false;
        }
        $dates = array_map(fn (string $id): string => $this->periodDates[$id], $this->periodIds);

        return $period !== null && isset($this->periodDates[$period]) && $this->periodDates[$period] < min($dates);
    }

    public static function limit(int $count): void
    {
        if ($count > 20000) {
            throw new DomainError('FINANCIAL_REPORT_LIMIT_EXCEEDED', 'Báo cáo vượt 20000 nguồn hoặc dòng; cần thu hẹp phạm vi.', 422);
        }
    }

    /** Count unique proven records, including nested legs, rather than only top-level report rows.
     * @param  array<string,mixed>  $manifest
     */
    public static function limitSources(array $manifest): void
    {
        $seen = [];
        $walk = function (array $facts) use (&$walk, &$seen): void {
            if (isset($facts['id']) && is_string($facts['id'])) {
                $seen[$facts['id']] = true;
                self::limit(count($seen));
            }
            foreach ($facts as $value) {
                if (is_array($value)) {
                    $walk($value);
                }
            }
        };
        $walk($manifest);
    }

    public static function check(bool $condition): void
    {
        if (! $condition) {
            throw new DomainError('FINANCIAL_REPORT_SOURCE_INCONSISTENT', 'Nguồn báo cáo không khớp chuỗi chứng từ đã xác minh.', 409);
        }
    }
}

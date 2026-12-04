<?php

declare(strict_types=1);

namespace App\Livewire\Reports\Payments;

use App\Modules\Reporting\Financial\Services\FinancialReportPresenter;
use App\Support\Display\MoneyFormatter;
use Carbon\CarbonImmutable;

final class ReportDisplay
{
    private const array COUNTS = [
        'receipt_count' => 'Số phiếu thu', 'correction_count' => 'Số quyết định sửa', 'unavailable_count' => 'Nguồn thiếu biên bản gốc',
        'unknown_accounts' => 'Tài khoản chưa có số đối chiếu', 'ready_accounts' => 'Tài khoản đã đối chiếu',
        'customer_count' => 'Số khách', 'site_count' => 'Số điểm', 'session_count' => 'Số phiên quỹ', 'root_count' => 'Số phân bổ gốc',
        'obligation_count' => 'Số nghĩa vụ hoàn', 'pending_review_count' => 'Số hồ sơ xử lý tiền chờ duyệt',
    ];

    private const array LABELS = [
        'DRAFT' => 'Nháp', 'SUBMITTED' => 'Chờ duyệt', 'APPROVED' => 'Đã duyệt', 'REJECTED' => 'Đã từ chối',
        'PENDING_CONFIRMATION' => 'Chờ người nhận xác nhận',
        'ORIGINAL' => 'Biên bản đã chốt', 'EFFECTIVE' => 'Sau đối soát', 'SALES_DOCUMENTS' => 'Theo chứng từ bán hàng',
        'POSTED_LEDGER' => 'Theo sổ nợ đã ghi', 'OPEN' => 'Quỹ đang mở', 'COUNTING' => 'Đang kiểm đếm', 'CLOSED' => 'Đã chốt',
        'LEGACY_UNAVAILABLE' => 'Không có biên bản quỹ B17', 'ORIGINAL_COUNT_UNAVAILABLE' => 'Chưa có biên bản gốc để đối chiếu',
        'SHIFT_NOT_CLOSED' => 'Ca chưa được chốt', 'READY' => 'Đã đối chiếu', 'NOT_INITIALIZED_AT_AS_OF' => 'Chưa đối chiếu tại mốc này',
        'CURRENT_SALE' => 'Tiền bán hiện tại', 'DEBT_COLLECTION' => 'Thu nợ cộng dồn', 'REFUND_PAYABLE' => 'Tiền nhận phải hoàn',
        'CUSTOMER' => 'Khách hàng', 'AMOUNT' => 'Số tiền', 'CORRECTION' => 'Sửa phiếu thu', 'RETURN' => 'Nhận hàng trả', 'VOID' => 'Đảo bán',
        'NEXT_SHIFT' => 'Chuyển sang ca sau', 'MANAGER' => 'Giao quản lý', 'RETAINED' => 'Người cũ tiếp tục giữ',
        'PENDING' => 'Đang chờ xác minh', 'POSTED' => 'Đã ghi nhận', 'CANCELLED' => 'Đã xác minh chưa giao và hủy',
        'PENDING_REVIEW' => 'Chờ duyệt xử lý tiền', 'APPROVED_PENDING_PAYOUT' => 'Đã duyệt, chờ chi', 'SETTLED' => 'Đã giải quyết',
        'SENT' => 'Đã gửi phân bổ', 'PARTIALLY_RECEIVED' => 'Đã nhận một phần', 'RECEIVED' => 'Đã thực nhận',
        'DISPUTED' => 'Đang tranh chấp', 'RESOLVED' => 'Đã giải quyết trách nhiệm', 'RECEIVED_AND_RESOLVED' => 'Đã nhận và giải quyết trách nhiệm',
        'DISPUTE_ACK' => 'Ghi nhận tranh chấp', 'RESPONSIBILITY_DECISION' => 'Quyết định trách nhiệm',
        'OPENING' => 'Mở quỹ từ nguồn nhận', 'FUNDING' => 'Cấp thêm từ nguồn nhận',
        'ORIGIN_COHORT' => 'Theo nguồn gốc trong kỳ', 'ACTIVITY_ONLY' => 'Chỉ phát sinh xử lý trong khoảng',
    ];

    /**
     * @param  array<string,mixed>  $values
     * @return list<array{key:string,label:string,value:string}>
     */
    public static function metrics(array $values): array
    {
        $labels = [...FinancialReportPresenter::AMOUNT_LABELS, ...self::COUNTS,
            'raw_sales_amount' => 'Doanh số gốc', 'raw_sales_qty' => 'Khối lượng bán gốc', 'sold_qty' => 'Khối lượng bán',
            'void_amount' => 'Giá trị đảo bán gốc', 'void_effective_amount' => 'Giá trị đảo bán sau điều chỉnh', 'void_qty' => 'Khối lượng đảo bán',
            'returned_qty' => 'Khối lượng đã trả', 'return_base_amount' => 'Giá trị trả theo giá gốc',
            'return_sellable_qty' => 'Trả về bán được', 'return_hold_qty' => 'Trả về cách ly', 'return_destroy_qty' => 'Trả đã hủy',
            'price_correction_delta' => 'Chênh lệch sửa giá', 'linked_void_delta' => 'Chênh sửa giá gắn đảo bán',
            'linked_return_delta' => 'Chênh sửa giá gắn hàng trả',
            'amount' => 'Số tiền', 'signed_amount' => 'Phát sinh có dấu', 'activity_accepted_amount' => 'Thực nhận phát sinh trong khoảng',
            'activity_documented_amount' => 'Trách nhiệm được quyết định trong khoảng', 'pending_review_amount' => 'Giá trị chờ duyệt xử lý tiền'];
        $metrics = [];
        foreach ($labels as $key => $label) {
            if (! array_key_exists($key, $values) || (! is_string($values[$key]) && ! is_int($values[$key]) && $values[$key] !== null)) {
                continue;
            }
            $unit = str_ends_with($key, '_qty') ? 'kg' : ($key === 'orders_count' || isset(self::COUNTS[$key]) ? 'count' : 'VND');
            $metrics[] = ['key' => $key, 'label' => $label, 'value' => self::value($values[$key], $unit)];
        }

        return $metrics;
    }

    public static function value(string|int|null $value, string $unit): string
    {
        if ($value === null) {
            return 'Chưa xác định';
        }
        if ($unit === 'VND') {
            return MoneyFormatter::currency($value);
        }

        return $unit === 'kg' ? str_replace('.', ',', (string) $value).' kg' : MoneyFormatter::format((string) $value);
    }

    public static function label(string $value): string
    {
        return self::LABELS[$value] ?? $value;
    }

    public static function time(?string $value): string
    {
        return $value === null ? 'Chưa ghi nhận' : CarbonImmutable::parse($value)->setTimezone(config('crm.business_timezone'))->format('d/m/Y H:i:s.u');
    }
}

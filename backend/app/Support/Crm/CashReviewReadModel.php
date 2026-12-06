<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** ST-007: effective period receipts and independently current management queues. */
final readonly class CashReviewReadModel
{
    public const string BASIS = 'EFFECTIVE_RECEIPTS_AND_RETURN_PAYOUTS';

    public function __construct(private CashReviewAccess $access, private ReadSnapshot $snapshot,
        private CashReviewSourceProof $proof, private Clock $clock, private CanonicalPayload $canonical) {}

    /** @param array{site_id:?string,kind:string,page:int} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($actor, $scope, $filters, $asOf, $forExport): array {
            $period = $this->period($db, $scope['payment_site_ids']);
            $facts = $this->proof->capture($db, $actor, $scope, $period, $asOf);
            $rows = array_values(array_filter($facts['rows'], static fn (array $row): bool => $filters['kind'] === 'all' || $row['kind'] === $filters['kind']));
            $total = count($rows);
            $last = max(1, (int) ceil($total / 3));
            $page = min($filters['page'], $last);
            $sites = $db->table('sites')->whereIn('id', $scope['site_ids'])->orderBy('id')->get(['id', 'code', 'name']);
            $selected = $sites->firstWhere('id', $scope['selected_site_id']);
            $semantics = [
                'receipts' => 'Phiếu thu hiệu lực đã kiểm chứng, không phải tiền khách đưa. Tiền thừa trả lại không tính vào thực thu. Thu ngay và thu nợ là hai cấu phần riêng; không cộng tiền giữ lại thêm lần nữa.',
                'period' => 'Ba chỉ số tiền và danh sách chứng từ thuộc một kỳ ACTIVE duy nhất có sạp trong phạm vi phiếu thu. Bộ lọc loại và phân trang không đổi các chỉ số. Không suy đoán kỳ khi thiếu hoặc không duy nhất.',
                'mixed' => 'Thanh toán có cả tiền bán hàng và thu nợ cũ chỉ có một dòng bán hàng, số dòng là toàn bộ tiền giữ lại hiệu lực. Bộ lọc thu nợ chỉ chọn phiếu thu nợ riêng; chỉ số thu nợ gồm cả cấu phần thu nợ trong thanh toán hỗn hợp.',
                'refunds' => 'Chỉ tính tiền đã thực chi cho hoàn trả hàng gốc RETURN trong kỳ, không gồm hoàn do hủy/sửa tài chính. Số còn phải hoàn là nghĩa vụ trả hàng đã duyệt còn lại tại thời điểm đọc trong toàn bộ các kỳ, không phải tiền đã chi hay tiền đang giữ chỗ.',
                'queue' => 'Hàng chờ kiểm quỹ đã gửi và phiếu nộp tiền đang chờ đúng người nhận là trạng thái hiện tại qua mọi kỳ. Duyệt kiểm quỹ chỉ ghi quyết định; không tự chốt ca hoặc sửa số tiền quỹ. Xác nhận nộp tiền chỉ ghi số thực nhận sau xem trước.',
            ];
            $public = ['as_of' => $asOf, 'captured_at' => $asOf, 'basis' => self::BASIS, 'filters' => [...$filters, 'page' => $page],
                'scope' => ['site_ids' => $scope['site_ids'], 'payment_site_ids' => $scope['payment_site_ids'],
                    'cash_site_ids' => $scope['cash_site_ids'], 'remit_site_ids' => $scope['remit_site_ids'],
                    'selected_site' => $selected === null ? null : ['id' => $selected->id, 'label' => $selected->code.' · '.$selected->name],
                    'payments_label' => $scope['payment_site_ids'] === [] ? 'Chưa có quyền xem phiếu thu tại sạp đã chọn'
                        : 'Phiếu thu trong '.count($scope['payment_site_ids']).' sạp được phân quyền',
                    'queue_label' => 'Kiểm quỹ trong '.count($scope['cash_site_ids']).' sạp; nộp tiền chỉ các phiếu gửi đến tài khoản hiện tại'],
                'period' => $period, 'summary' => $facts['summary'], 'queue' => $facts['queue'],
                'receipts' => ['available' => $scope['payment_site_ids'] !== [] && $period['available'],
                    'rows' => array_slice($rows, ($page - 1) * 3, 3),
                    'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 3]],
                'semantics' => $semantics];
            // The actor-bound keyed digest neither exposes proof metadata nor
            // becomes stale merely because the clock or current page changed.
            $public['source_fingerprint'] = hash_hmac('sha256', $this->canonical->hash([
                'actor_id' => $actor->id, 'scope' => $scope, 'basis' => self::BASIS,
                'kind' => $filters['kind'], 'period' => $period, 'facts' => $facts['fingerprint'], 'semantics' => $semantics,
                'sites' => $sites->map(static fn (stdClass $row): array => (array) $row)->all(),
            ]), (string) config('app.key'));
            if ($forExport) {
                $public['_export_rows'] = $rows;
                $public['_access_scope'] = $scope;
            }

            return $public;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @param list<string> $siteIds
     * @return array<string,mixed>
     */
    private function period(Connection $db, array $siteIds): array
    {
        $empty = ['available' => false, 'reason' => 'PAYMENTS_SCOPE_UNAVAILABLE', 'id' => null, 'code' => null, 'label' => null, 'start_date' => null, 'end_date' => null];
        if ($siteIds === []) {
            return $empty;
        }
        $active = $db->table('business_periods as p')->where('p.status', 'ACTIVE')
            ->whereExists(static fn (Builder $q): Builder => $q->selectRaw('1')->from('business_period_sites as ps')
                ->whereColumn('ps.business_period_id', 'p.id')->whereIn('ps.site_id', $siteIds))
            ->orderBy('p.id')->limit(2)->get(['p.id', 'p.code', 'p.label', 'p.start_date', 'p.end_date']);
        if ($active->count() !== 1) {
            return [...$empty, 'reason' => $active->isEmpty() ? 'NO_ACTIVE_PERIOD' : 'AMBIGUOUS_ACTIVE_PERIOD'];
        }
        $period = $active->first();
        $participants = $db->table('business_period_sites')->where('business_period_id', $period->id)->whereIn('site_id', $siteIds)
            ->where('participation_status', 'PARTICIPATING')->pluck('site_id')->all();
        $available = count(array_unique($participants)) === count($siteIds);

        return ['available' => $available, 'reason' => $available ? null : 'PERIOD_OUTSIDE_SCOPE', 'id' => $period->id,
            'code' => $period->code, 'label' => $period->label, 'start_date' => $period->start_date, 'end_date' => $period->end_date];
    }
}

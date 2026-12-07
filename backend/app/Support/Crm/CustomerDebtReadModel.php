<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Catalog\PhoneNumber;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use stdClass;

/** ST-006 shared wholesale identities and proven, all-selected-site receivables. */
final readonly class CustomerDebtReadModel
{
    public const string BASIS = 'PROVEN_RECEIVABLE_PREFIX_AT_AS_OF';

    private const array AMOUNTS = ['opening_amount', 'purchase_amount', 'paid_at_sale_amount', 'collection_amount', 'return_adjustment_amount', 'current_debt'];

    public function __construct(private CustomerDebtAccess $access, private ReadSnapshot $snapshot,
        private CustomerDebtSourceProof $proof, private CanonicalPayload $canonical, private Clock $clock) {}

    /** @param array{search:string,site_id:?string,page:int,customer_id:?string} $filters
     * @return array<string,mixed>
     */
    public function read(User $actor, array $filters, bool $forExport = false): array
    {
        $scope = $this->access->scope($actor, $filters['site_id']);
        $asOf = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        $result = $this->snapshot->run(function (Connection $db) use ($actor, $filters, $scope, $asOf, $forExport): array {
            $columns = ['id', 'code', 'name', 'phone', 'phone_normalized', 'is_active', 'version', 'updated_at'];
            $metadata = $db->table('customers')->where('type', 'WHOLESALE')->orderBy('id')->limit(CustomerDebtSourceProof::LIMIT + 1)->get($columns);
            $sites = $db->table('sites')->whereIn('id', $scope['site_ids'])->orderBy('code')->orderBy('id')->get(['id', 'code', 'name']);
            if ($metadata->count() > CustomerDebtSourceProof::LIMIT || $metadata->count() * $sites->count() > CustomerDebtSourceProof::LIMIT) {
                throw new DomainError('CUSTOMER_DEBT_SOURCE_LIMIT', 'Phạm vi vượt giới hạn 20.000 khách-sạp; hãy chọn một sạp để thu hẹp.', 422);
            }
            $period = $this->period($db, $scope['site_ids'], $scope['financial']);
            $customerIds = array_values($metadata->map(static fn (stdClass $customer): string => $customer->id)->all());
            $activity = $scope['financial'] ? $this->proof->capture($db, $scope['site_ids'], $customerIds, $period, $asOf)
                : ['accounts' => [], 'fingerprint' => null];
            $project = function (stdClass $customer) use ($scope, $sites, $activity): array {
                $siteFacts = [];
                $labels = [];
                foreach ($sites as $site) {
                    $fact = $activity['accounts'][$customer->id.'|'.$site->id] ?? null;
                    $siteFacts[] = $fact;
                    if ($scope['financial'] && $fact !== null && $fact['account_id'] !== null) {
                        $labels[] = $site->name;
                    }
                }
                $available = $scope['financial'] && $this->allAvailable($siteFacts, 'available');

                return ['id' => $customer->id, 'code' => $customer->code, 'name' => $customer->name, 'phone' => $customer->phone,
                    'is_active' => (bool) $customer->is_active, 'version' => (int) $customer->version, 'site_labels' => $labels,
                    'debt_available' => $available, 'current_debt' => $available ? $this->sum($siteFacts, 'current_debt') : null,
                    'credit_limit' => null, 'credit_usage_pct' => null];
            };
            $query = $this->customers($db, $filters['search']);
            $total = (clone $query)->count();
            $last = max(1, (int) ceil($total / 3));
            $page = min($filters['page'], $last);
            if ($filters['customer_id'] !== null) {
                $target = (clone $query)->where('id', $filters['customer_id'])->first(['id', 'code']);
                abort_if($target === null, 404);
                // A link from a return must open this customer's profile, even
                // when a different customer occupies the requested list page.
                $preceding = (clone $query)->where(static fn (Builder $q): Builder => $q->where('code', '<', $target->code)
                    ->orWhere(static fn (Builder $same): Builder => $same->where('code', $target->code)->where('id', '<', $target->id)))->count();
                $page = intdiv($preceding, 3) + 1;
            }
            $rows = (clone $query)->offset(($page - 1) * 3)->limit(3)->get($columns)->map($project)->all();
            $selected = $rows[0] ?? null;
            foreach ($rows as $row) {
                if ($row['id'] === $filters['customer_id']) {
                    $selected = $row;
                    break;
                }
            }
            $profileRows = [];
            if ($selected !== null) {
                foreach ($sites as $site) {
                    $fact = $activity['accounts'][$selected['id'].'|'.$site->id] ?? null;
                    $profileRows[] = ['site_id' => $site->id, 'site_code' => $site->code, 'site_name' => $site->name,
                        'account_id' => $fact['account_id'] ?? null, 'initialization_status' => $fact['initialization_status'] ?? 'UNAVAILABLE',
                        'available' => $fact['available'] ?? false, 'flows_available' => $fact['flows_available'] ?? false,
                        ...$this->amounts($fact), 'credit_limit' => null];
                }
            }
            $profileKnown = $selected !== null && $scope['financial'] && $this->allAvailable($profileRows, 'available');
            $profileFlows = $profileKnown && $this->allAvailable($profileRows, 'flows_available');
            $profileTotal = ['available' => $profileKnown, 'flows_available' => $profileFlows];
            foreach (self::AMOUNTS as $field) {
                $profileTotal[$field] = ($field === 'current_debt' ? $profileKnown : $profileFlows) ? $this->sum($profileRows, $field) : null;
            }
            $facts = array_values($activity['accounts']);
            // Empty shared catalog has a proven zero only when financial scope exists.
            $debtKnown = $scope['financial'] && $this->allAvailable($facts, 'available', true);
            $flowKnown = $scope['financial'] && $period['available'] && $this->allAvailable($facts, 'flows_available', true);
            $indebtedCount = $debtKnown ? $metadata->map($project)->filter(static fn (array $row): bool => BigInteger::of($row['current_debt'])->isPositive())->count() : null;
            $purchaseCount = $flowKnown ? array_sum(array_column($facts, 'purchase_count')) : null;
            $summary = [
                'current_debt' => ['available' => $debtKnown, 'amount' => $debtKnown ? $this->sum($facts, 'current_debt') : null,
                    'caption' => $debtKnown ? 'Trên '.$indebtedCount.' khách sỉ đang nợ' : $this->unavailableCaption($scope['financial'], false)],
                'deferred_purchases' => ['available' => $flowKnown, 'amount' => $flowKnown ? $this->sum($facts, 'deferred_amount') : null,
                    'purchase_count' => $purchaseCount,
                    'caption' => $flowKnown ? $purchaseCount.' đơn mua thiếu trong kỳ' : $this->unavailableCaption($scope['financial'], true)],
                'repayment_and_returns' => ['available' => $flowKnown,
                    'amount' => $flowKnown ? (string) BigInteger::of($this->sum($facts, 'collection_amount'))->negated()->plus($this->sum($facts, 'return_offset_amount')) : null,
                    'collection_amount' => $flowKnown ? (string) BigInteger::of($this->sum($facts, 'collection_amount'))->negated() : null,
                    'return_offset_amount' => $flowKnown ? $this->sum($facts, 'return_offset_amount') : null,
                    'caption' => $flowKnown ? 'Thu nợ và cấn trả trong kỳ' : $this->unavailableCaption($scope['financial'], true)],
                'credit_warnings' => ['available' => false, 'count' => null, 'caption' => 'Chưa có hạn mức tín dụng'],
            ];
            $selectedSite = $sites->firstWhere('id', $filters['site_id']);
            $semantics = [
                'debt' => 'Công nợ là prefix liên tục của sổ đã đối chiếu chứng từ, theo thời điểm ghi sổ và hoàn tất lệnh. Thiếu khởi tạo tại bất kỳ sạp đã chọn thì tổng để trống, không cộng một phần.',
                'period' => 'Phát sinh chỉ thuộc một kỳ ACTIVE duy nhất và sạp tham gia hợp lệ. Phát sinh kỳ khác xen giữa không được đoán thành số đầu kỳ. Bốn chỉ số tính toàn bộ khách sỉ, độc lập tìm kiếm và phân trang.',
                'purchases' => 'Mua trong kỳ lấy tổng và tiền trả tại thanh toán gốc bất biến; chỉ số mua chịu lấy phần ghi nợ tại thanh toán, không phải toàn bộ doanh số.',
                'collection' => 'Cột thu nợ mang dấu âm, gồm thu nợ riêng và tiền dư thanh toán được thu vào nợ cũ. Không trừ lần nữa khoản tiền trả tại thanh toán.',
                'return_adjustment' => 'Bù trừ trả/hủy và điều chỉnh là tổng có dấu của RETURN_DEBT_CANCEL, ADJUSTMENT và CORRECTION trong kỳ. Chỉ số thu nợ cộng bù trừ không gồm điều chỉnh.',
                'limits' => 'Chưa có nguồn hạn mức tín dụng hoặc quy tắc cảnh báo 85%; không suy diễn hạn mức từ số dư.',
            ];
            $public = ['as_of' => $asOf, 'captured_at' => $asOf, 'basis' => self::BASIS,
                'filters' => [...$filters, 'page' => $page, 'customer_id' => $selected['id'] ?? null], 'capabilities' => ['manage' => $scope['manage']],
                'scope' => ['site_ids' => $scope['site_ids'], 'financial' => $scope['financial'],
                    'label' => 'Công nợ trong '.count($scope['site_ids']).' sạp được phân quyền; không đại diện sạp ngoài phạm vi',
                    'selected_site' => $selectedSite === null ? null : ['id' => $selectedSite->id, 'label' => $selectedSite->code.' · '.$selectedSite->name]],
                'period' => $period, 'summary' => $summary,
                'customers' => ['rows' => $rows, 'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total, 'per_page' => 3]],
                'selected_customer_id' => $selected['id'] ?? null,
                'profile' => ['customer' => $selected, 'rows' => $profileRows, 'total' => $profileTotal], 'semantics' => $semantics];
            $public['source_fingerprint'] = hash_hmac('sha256', $this->canonical->hash([
                'actor_id' => $actor->id, 'scope' => $scope, 'basis' => self::BASIS, 'search' => $filters['search'],
                'metadata' => $metadata->map(static fn (stdClass $row): array => (array) $row)->all(),
                'sites' => $sites->map(static fn (stdClass $row): array => (array) $row)->all(), 'period' => $period,
                'activity' => $activity['fingerprint'], 'summary' => $summary, 'semantics' => $semantics,
            ]), (string) config('app.key'));
            if ($forExport) {
                $public['_export_rows'] = (clone $query)->limit(CustomerDebtSourceProof::LIMIT)->get($columns)->map($project)->all();
                $public['_access_scope'] = $scope;
            }

            return $public;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    private function customers(Connection $db, string $search): Builder
    {
        $query = $db->table('customers')->where('type', 'WHOLESALE');
        if ($search !== '') {
            $needle = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $phone = preg_match('/\A[-+0-9().\s]+\z/u', $search) === 1 ? PhoneNumber::normalize($search) : null;
            $query->where(static function (Builder $query) use ($needle, $phone): void {
                $query->whereRaw("name LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("phone LIKE ? ESCAPE '!'", [$needle]);
                if ($phone !== null) {
                    $query->orWhere('phone_normalized', 'like', '%'.$phone.'%');
                }
            });
        }

        return $query->orderBy('code')->orderBy('id');
    }

    /** @param list<string> $siteIds
     * @return array<string,mixed>
     */
    private function period(Connection $db, array $siteIds, bool $financial): array
    {
        $empty = ['available' => false, 'reason' => 'FINANCIAL_SCOPE_UNAVAILABLE', 'id' => null, 'code' => null, 'label' => null, 'start_date' => null, 'end_date' => null];
        if (! $financial) {
            return $empty;
        }
        $active = $db->table('business_periods as p')->where('p.status', 'ACTIVE')
            ->whereExists(static fn (Builder $participants): Builder => $participants->selectRaw('1')->from('business_period_sites as ps')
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

    /** @param list<array<string,mixed>|null> $rows */
    private function allAvailable(array $rows, string $field, bool $empty = false): bool
    {
        return ($empty || $rows !== []) && array_all($rows, static fn (?array $row): bool => $row !== null && ($row[$field] ?? false) === true);
    }

    /** @param list<array<string,mixed>|null> $rows */
    private function sum(array $rows, string $field): string
    {
        $sum = BigInteger::zero();
        foreach ($rows as $row) {
            $sum = $sum->plus($row[$field] ?? '0');
        }

        return (string) $sum;
    }

    /** @param array<string,mixed>|null $fact
     * @return array<string,mixed>
     */
    private function amounts(?array $fact): array
    {
        $amounts = [];
        foreach (self::AMOUNTS as $field) {
            $amounts[$field] = $fact[$field] ?? null;
        }

        return $amounts;
    }

    private function unavailableCaption(bool $financial, bool $period): string
    {
        return ! $financial ? 'Chưa đủ quyền theo sạp'
            : ($period ? 'Chưa đủ dữ liệu theo kỳ' : 'Chưa khởi tạo đủ công nợ');
    }
}

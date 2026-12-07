<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Task-specific choices and exact duplicate delivery evidence; never posts stock. */
final readonly class DirectReceiptCreateReadModel
{
    public const int OPTIONS_LIMIT = 20000;

    public function __construct(private DirectReceiptCreateAccess $access, private ReadSnapshot $snapshot,
        private Clock $clock, private PlanDetailSource $source) {}

    /** @return array<string,mixed> */
    public function page(User $actor, ?string $siteId = null): array
    {
        $scope = $this->access->scope($actor, $siteId);
        $result = $this->snapshot->run(function (Connection $db) use ($scope, $siteId): array {
            $query = $db->table('sites')->whereIn('id', $scope['site_ids'])->where('is_active', true);
            $this->bounded($db, clone $query);
            $countingSites = $db->table('shifts')->whereIn('site_id', $scope['site_ids'])->where('status', 'COUNTING')
                ->distinct()->pluck('site_id')->all();
            $sites = $query->orderBy('code')->orderBy('id')->get(['id', 'code', 'name'])
                ->map(static fn (stdClass $row): array => ['id' => (string) $row->id, 'code' => (string) $row->code,
                    'name' => (string) $row->name, 'label' => $row->name.($scope['states'][$row->id]['can_post'] ? ' (Sẵn sàng)'
                        : (in_array($row->id, $countingSites, true) ? ' (Đang kiểm kê · Khóa)' : ' (Chưa sẵn sàng · Khóa)')),
                    ...$scope['states'][$row->id]])->values()->all();
            abort_if($sites === [], 403);
            $firstReady = collect($sites)->firstWhere('can_post', true);

            return ['sites' => $sites, 'initialSiteId' => $siteId ?? ($firstReady['id'] ?? $sites[0]['id']),
                'initialDate' => $this->clock->now()->setTimezone(new DateTimeZone(config('crm.business_timezone', 'Asia/Ho_Chi_Minh')))->format('Y-m-d')];
        });
        $this->access->assertCurrent($actor, $scope);

        return [...$result, ...$this->access->pagePermissions($actor)];
    }

    /** @return array<string,mixed> */
    public function options(User $actor, string $siteId): array
    {
        $scope = $this->access->scope($actor, $siteId);
        $result = $this->snapshot->run(function (Connection $db) use ($scope, $siteId): array {
            $site = $db->table('sites')->where('id', $siteId)->where('is_active', true)->first(['id', 'code', 'name']);
            abort_if($site === null, 403);
            $suppliers = $db->table('suppliers')->where('is_active', true);
            $products = $db->table('products')->where('is_active', true);
            $this->bounded($db, clone $suppliers);
            $this->bounded($db, clone $products);
            $project = static fn (stdClass $row): array => ['id' => (string) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name];
            $productRows = $products->orderBy('code')->orderBy('id')->get(['id', 'code', 'name', 'image_attachment_id']);
            $imageIds = $productRows->pluck('image_attachment_id')->filter()->unique()->values()->all();
            $images = $db->table('attachments')->whereIn('id', $imageIds)->get(['id', 'site_id', 'purpose', 'disk', 'path'])->keyBy('id');
            $productOptions = $productRows->map(static function (stdClass $row) use ($project, $images, $scope): array {
                $image = $images->get($row->image_attachment_id);
                // Mirror AttachmentPolicy + the Office endpoint's site fallback.
                // The linked product establishes relatedness; no catalog grant is
                // added to direct receiving merely to make its photo available.
                $allowed = $image !== null && $image->purpose === 'PRODUCT_IMAGE' && $image->disk === 'local'
                    && str_starts_with($image->path, 'catalog/')
                    && ($scope['image_manage'] || ($image->site_id === null ? $scope['image_site_ids'] !== [] : in_array($image->site_id, $scope['image_site_ids'], true)));

                return [...$project($row), 'image_available' => $allowed,
                    'image_url' => $allowed ? '/api/office/v1/attachments/'.$image->id : null];
            })->values()->all();

            return ['as_of' => $this->asOf(), 'site' => $project($site), ...$scope['states'][$siteId],
                'suppliers' => $suppliers->orderBy('code')->orderBy('id')->get(['id', 'code', 'name'])->map($project)->values()->all(),
                'products' => $productOptions,
                'can_manage_cost' => in_array($siteId, $scope['cost_site_ids'], true), 'conditions' => ['SELLABLE', 'HOLD'],
                'limits' => ['lines' => 200, 'qty_scale' => 3, 'cost_scale' => 4, 'options' => self::OPTIONS_LIMIT],
                'semantics' => ['received_date' => 'Ngày trên biểu mẫu chỉ là ngày tham chiếu của chứng từ nội bộ; thời điểm ghi nhận, FIFO và hạn giá được server xác lập lúc xác nhận nhập kho.']];
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @return array<string,mixed> */
    public function delivery(User $actor, string $siteId, string $reference): array
    {
        $this->access->receiptRead($actor, $siteId);
        try {
            $result = $this->snapshot->run(function (Connection $db) use ($siteId, $reference): array {
                // Exact native ascii_bin uniqueness applies across FIELD and OFFICE,
                // regardless of supplier. No prefix, LIKE, or normalized matching.
                $receipt = $db->table('goods_receipts')->where('site_id', $siteId)
                    ->whereRaw('BINARY delivery_ref = BINARY ?', [$reference])->first(['id', 'code']);
                if ($receipt === null) {
                    return ['duplicate' => false];
                }
                $facts = $this->source->capture($db, 'RECEIPT', $receipt->id, $siteId, false, $this->asOf());
                if ($facts['receipt'] === null) {
                    throw new DomainError('DIRECT_RECEIPT_SOURCE_INCONSISTENT', 'Phiếu trùng chưa có đủ bằng chứng nhập kho để mở chi tiết.', 409);
                }

                return ['duplicate' => true, 'receipt' => ['id' => $receipt->id, 'code' => $receipt->code, 'url' => '/crm/goods-receipts/'.$receipt->id]];
            });
        } catch (DomainError|ModelNotFoundException $error) {
            $this->access->receiptRead($actor, $siteId);
            $limited = $error instanceof DomainError && $error->errorCode === 'PLAN_DETAIL_SOURCE_LIMIT';
            throw new DomainError($limited ? 'DIRECT_RECEIPT_SOURCE_LIMIT' : 'DIRECT_RECEIPT_SOURCE_INCONSISTENT',
                $limited ? 'Nguồn phiếu nhận vượt giới hạn đối chiếu đầy đủ.' : 'Phiếu trùng chưa có đủ bằng chứng nhập kho để mở chi tiết.', $limited ? 422 : 409);
        }
        $this->access->receiptRead($actor, $siteId);

        return $result;
    }

    private function asOf(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    private function bounded(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->selectRaw('1 as direct_receipt_option')->limit(self::OPTIONS_LIMIT + 1), 'direct_receipt_option_limit')->count() > self::OPTIONS_LIMIT) {
            throw new DomainError('DIRECT_RECEIPT_OPTIONS_LIMIT', 'Danh sách lựa chọn vượt giới hạn 20.000 bản ghi; chưa thể cung cấp đầy đủ biểu mẫu.', 422);
        }
    }
}

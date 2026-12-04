<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleGroup;
use App\Models\SaleItem;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Modules\Payments\Actions\PostSettlement;
use App\Modules\Payments\CheckoutResultLookup;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Services\PrepareSettlement;
use App\Modules\Sales\Data\SaleData;
use App\Modules\Sales\Notifications\SaleNotifications;
use App\Modules\Sales\Services\SaleAllocation;
use App\Modules\Sales\Services\SalePreviewToken;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PostSale
{
    public const string OPERATION = 'sales.post';

    public function __construct(private CommandRunner $commands, private SaleAllocation $allocation, private SalePreviewToken $tokens,
        private PostStockEvent $stock, private AuditWriter $audit, private Clock $clock,
        private CheckoutContextProvider $payments, private PrepareSettlement $settlements, private PostSettlement $posting, private Access $access,
        private CheckoutResultLookup $results, private SaleNotifications $saleNotifications) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $data = SaleData::from($input, posting: true);
        $this->access->authorize($actor, 'sales.view', $data->siteId);
        if ($data->amountTendered !== null) {
            $this->access->authorize($actor, 'payments.view', $data->siteId);
        }
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data->siteId);
        try {
            return $this->commands->run($context, [...$data->payload(), 'preview_token' => $data->previewToken], function () use ($actor, $data, $context): array {
                $paymentContext = $this->payments->prepare($actor, $data, lock: true);
                if ($paymentContext !== null) {
                    $this->tokens->confirmContext($actor, $data, $paymentContext->identityFacts());
                }
                try {
                    $prepared = $this->allocation->prepare($actor, $data, lock: true, cashPrepared: $paymentContext !== null);
                } catch (DomainError $error) {
                    if ($error->errorCode === 'INSUFFICIENT_STOCK') {
                        if ($paymentContext !== null) {
                            throw new DomainError('SETTLEMENT_PREVIEW_STALE', 'Tồn đã thay đổi. Giữ nội dung và xem lại phân bổ, thanh toán trước khi xác nhận.');
                        }
                        throw new DomainError('STOCK_CHANGED', 'Tồn không còn đủ cho bản phân bổ đã xem. Hãy xem lại trước khi xác nhận.');
                    }
                    throw $error;
                }
                $settlement = $paymentContext === null ? null : $this->settlements->checkout($paymentContext, $data, $prepared['total_amount']);
                $settlementFacts = $paymentContext === null ? null : $paymentContext->fingerprintFacts($settlement);
                $fingerprint = $this->tokens->confirm($actor, $data, $prepared['snapshot'], $settlementFacts, $paymentContext?->identityFacts());
                $shift = $prepared['shift'];
                $now = $this->clock->now();
                $sale = Sale::query()->create(['code' => $data->code ?? 'BH-'.$now->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Ymd').'-'.strtoupper(substr((string) Str::uuid(), -12)),
                    'site_id' => $data->siteId, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
                    'sale_kind' => $data->saleKind, 'customer_id' => $data->customerId, 'seller_id' => $actor->id, 'status' => 'POSTED', 'version' => 1,
                    'posted_at' => $now, 'total_qty' => $prepared['total_qty'], 'total_amount' => $prepared['total_amount'], 'preview_fingerprint' => $fingerprint, 'notes' => $data->notes]);
                $movements = [];
                foreach ($prepared['groups'] as $group) {
                    $savedGroup = SaleGroup::query()->create(['sale_id' => $sale->id, 'group_no' => $group['group_no'], 'product_id' => $group['product_id'],
                        'total_qty' => $group['total_qty'], 'unit_price' => $group['unit_price'], 'confirmed_amount' => $group['confirmed_amount'], 'rounding_rule' => 'LARGEST_REMAINDER_FIFO']);
                    foreach ($group['items'] as $item) {
                        SaleItem::query()->create(['sale_id' => $sale->id, 'sale_group_id' => $savedGroup->id, 'line_no' => $item['line_no'], 'product_id' => $group['product_id'],
                            'lot_id' => $item['lot_id'], 'qty' => $item['qty'], 'unit_price' => $group['unit_price'], 'exact_amount' => $item['exact_amount'],
                            'line_amount' => $item['line_amount'], 'rounding_allocation' => $item['rounding_allocation']]);
                        $movements[] = ['site_id' => $sale->site_id, 'location_id' => $item['location_id'], 'lot_id' => $item['lot_id'], 'condition' => 'SELLABLE',
                            'qty_delta' => Quantity::of('0')->minus(Quantity::of($item['qty']))->toString(), 'shift_id' => $sale->shift_id, 'business_period_id' => $sale->business_period_id];
                    }
                }
                $snapshot = $paymentContext !== null
                    ? $this->posting->stageCheckout($actor, $context, $sale, $paymentContext, $settlement, $fingerprint) : null;
                $event = $this->stock->post($actor, 'SALE', 'SALE', $sale->id, $context->requestKey, $movements);
                $result = ['document_id' => $sale->id, 'status' => 'POSTED', 'version' => 1, 'total_qty' => $sale->total_qty, 'total_amount' => $sale->total_amount,
                    'shift_id' => $sale->shift_id, 'business_period_id' => $sale->business_period_id, 'posted_at' => $now->format('Y-m-d\TH:i:s.u\Z'), 'stock_event_id' => $event->id,
                    ...($snapshot === null ? [] : $this->posting->finishCheckout($actor, $snapshot))];
                $this->audit->record($context, 'sales.posted', after: $result, documentId: $sale->id);
                $this->saleNotifications->posted($sale);

                return $result;
            }, fn (array $result) => $this->authorizeResult($actor, $context, $result, $data->amountTendered !== null));
        } catch (QueryException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062 && str_contains($error->getMessage(), 'sales_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã đơn bán đã tồn tại.']);
            }
            throw $error;
        }
    }

    /** @param array<string,mixed> $result */
    private function authorizeResult(User $actor, CommandContext $context, array $result, bool $cashExpected): void
    {
        if (! is_string($result['document_id'] ?? null)) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả yêu cầu thiếu đơn bán hợp lệ.', 404);
        }
        $sale = Sale::query()->whereKey($result['document_id'])->firstOrFail();
        $this->payments->result($actor, $sale);
        if ($sale->shift->operating_mode !== 'STOCK_AND_CASH') {
            if ($cashExpected) {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả thanh toán không thuộc ca tiền.', 404);
            }

            return;
        }
        $request = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $context->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $context->siteId)->first();
        if ($request === null) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Không tìm thấy yêu cầu của lần chốt bán.', 404);
        }
        if ($request->posted_at !== null) {
            $safe = $this->results->read($actor, $sale, $request, $result);
            if (array_diff_key($result, $safe) !== []) {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả yêu cầu không khớp lần chốt bán đã ghi sổ.', 404);
            }
        }
    }
}

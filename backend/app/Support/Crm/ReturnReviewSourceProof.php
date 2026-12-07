<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\User;
use App\Modules\Payments\Refunds\Services\RefundQuantityPresentation;
use App\Modules\Payments\Refunds\Sources\ReturnFinancialSourceProof;
use App\Modules\Payments\Refunds\Sources\ReturnStockSourceProof;
use App\Modules\Reporting\Financial\Services\ReportCommittedTime;
use App\Modules\Reporting\Financial\Services\ReportRefundHistory;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use JsonException;
use OverflowException;

/** Frozen return decisions and independently proven current cash progression; never a writer. */
final readonly class ReturnReviewSourceProof
{
    public const int LIMIT = 20000;

    public function __construct(private ReturnStockSourceProof $stock, private ReturnFinancialSourceProof $financial,
        private RefundQuantityPresentation $quantities, private ReportRefundHistory $refunds) {}

    /**
     * @param  array<string,mixed>  $scope
     * @return array{cases:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, User $actor, array $scope, string $asOf): array
    {
        try {
            return $this->captureSources($db, $scope, $asOf);
        } catch (DomainError $error) {
            if (str_starts_with($error->errorCode, 'RETURN_REVIEW_')) {
                throw $error;
            }
            if ($error->errorCode === 'FINANCIAL_REPORT_LIMIT_EXCEEDED') {
                $this->limited();
            }
            $this->inconsistent();
        } catch (InvalidArgumentException|OverflowException|JsonException) {
            $this->inconsistent();
        }
    }

    /** @param array<string,mixed> $scope
     * @return array{cases:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    private function captureSources(Connection $db, array $scope, string $asOf): array
    {
        if ($db->getName() !== 'mysql_report' || $db->transactionLevel() !== 1) {
            throw new \LogicException('Return review requires its owning report snapshot.');
        }
        $this->preflight($db, $scope['site_ids']);
        $resolutionRows = $db->table('return_financial_resolutions')->whereIn('site_id', $scope['payment_site_ids'])
            ->whereIn('source_kind', ['RETURN', 'VOID'])->orderBy('id')->get();
        $sources = $resolutions = [];
        foreach ($resolutionRows as $resolution) {
            $key = $resolution->source_kind.'|'.$resolution->source_id;
            if (isset($resolutions[$key])) {
                $this->inconsistent();
            }
            $resolutions[$key] = $resolution;
            $sources[$key] = ['kind' => $resolution->source_kind, 'id' => $resolution->source_id, 'site_id' => $resolution->site_id];
        }
        foreach (['RETURN' => 'sale_returns', 'VOID' => 'sale_corrections'] as $kind => $table) {
            $query = $db->table($table)->whereIn('site_id', $scope['sales_site_ids'])->where('status', 'POSTED');
            if ($kind === 'VOID') {
                $query->where('type', 'VOID');
            }
            foreach ($query->orderBy('id')->get(['id', 'site_id']) as $row) {
                $sources[$kind.'|'.$row->id] = ['kind' => $kind, 'id' => $row->id, 'site_id' => $row->site_id];
            }
        }
        if (count($sources) > self::LIMIT) {
            $this->limited();
        }
        $cases = $manifest = $lookups = [];
        foreach ($sources as $key => $source) {
            $stock = $this->stock->read($source['kind'], $source['id'], $db->getName());
            $body = $stock->body;
            if ($body['site_id'] !== $source['site_id']) {
                $this->inconsistent();
            }
            if (! ReportCommittedTime::reached($db, $body['source_request_result_id'], $body['source_posted_at'], $asOf)) {
                continue;
            }
            $sales = in_array($body['site_id'], $scope['sales_site_ids'], true);
            $payment = in_array($body['site_id'], $scope['payment_site_ids'], true);
            $customers = in_array($body['site_id'], $scope['customer_site_ids'], true);
            $cash = $payment && in_array($body['site_id'], $scope['cash_site_ids'], true);
            $prefix = $body['source_manifest']['prefix'];
            $bucket = $source['kind'] === 'RETURN' ? 'returns' : 'corrections';
            $original = null;
            foreach ($prefix[$bucket] as $row) {
                if ($row['id'] === $source['id']) {
                    $original = $row;
                    break;
                }
            }
            if ($original === null) {
                $this->inconsistent();
            }
            $sale = $prefix['sale'];
            $site = $this->lookup($db, 'sites', $body['site_id'], ['id', 'code', 'name'], $lookups);
            if ($site === null) {
                $this->inconsistent();
            }
            $resolution = $resolutions[$key] ?? null;
            $state = $finance = $obligation = null;
            $payouts = [];
            $policy = null;
            $legacy = $void = $classified = false;
            $quantity = $sales ? $this->stockQuantities($prefix, $original, $source['kind']) : null;
            $customerKind = null;
            if ($payment && $resolution !== null && ReportCommittedTime::reached($db, $resolution->create_request_result_id, $resolution->created_at, $asOf)) {
                $state = $this->financial->read($resolution->id, $db->getName());
                $h = $state->body['resolution'];
                if ($h['source_kind'] !== $source['kind'] || $h['source_id'] !== $source['id'] || $h['site_id'] !== $body['site_id']) {
                    $this->inconsistent();
                }
                $policy = $h['settlement_policy'];
                $customerKind = $h['beneficiary_kind'];
                $classified = true;
                $legacy = $source['kind'] === 'RETURN' && $policy === 'LEGACY_MANUAL_SPLIT';
                $approved = in_array($h['status'], ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true)
                    && $h['approve_request_result_id'] !== null && $h['approved_at'] !== null
                    && ReportCommittedTime::reached($db, $h['approve_request_result_id'], $h['approved_at'], $asOf);
                $finance = ['resolution_id' => $h['id'], 'policy' => $policy, 'basis_kind' => $h['basis_kind'],
                    'status' => $approved ? $h['status'] : 'PENDING_REVIEW', 'effective_status' => $approved ? $h['status'] : 'PENDING_REVIEW',
                    'version' => $approved ? $h['version'] : 1, 'R' => $h['return_value'],
                    'reason' => $h['reason'], 'evidence_note' => $approved ? $h['evidence_note'] : null,
                    'legacy_evidence_note' => $approved ? $h['legacy_evidence_note'] : null,
                    'created_at' => $this->iso($h['created_at']), 'created_by' => $h['created_by'],
                    'creator' => $h['created_by'] === null ? null : $this->lookup($db, 'users', $h['created_by'], ['id', 'name'], $lookups),
                    'approved_at' => $approved ? $this->iso($h['approved_at']) : null,
                    'approved_by' => $approved ? $h['approved_by'] : null,
                    'approver' => $approved && $h['approved_by'] !== null ? $this->lookup($db, 'users', $h['approved_by'], ['id', 'name'], $lookups) : null,
                    'D' => $approved && $customers ? ($h['account_balance_before'] ?? ($policy === 'DEBT_FIRST' ? '0' : null)) : null,
                    'C' => $approved ? $h['debt_cancel_amount'] : null, 'F' => $approved ? $h['refund_amount'] : null,
                    'debt_after' => $approved && $customers ? ($h['account_balance_after'] ?? ($policy === 'DEBT_FIRST' ? '0' : null)) : null,
                    'paid' => null, 'remaining' => null];
                if ($approved && $h['refund_amount'] === '0') {
                    if ($h['refund_obligation_id'] !== null) {
                        $this->inconsistent();
                    }
                    $finance['paid'] = $finance['remaining'] = '0';
                } elseif ($approved) {
                    if ($h['refund_obligation_id'] === null) {
                        $this->inconsistent();
                    }
                    $progress = $this->refunds->read($db, $h['refund_obligation_id'], $asOf);
                    if (! $progress['available']) {
                        $this->inconsistent();
                    }
                    if ($progress['creation']['source_type'] !== 'RETURN' || $progress['creation']['source_id'] !== $h['id']
                        || $progress['creation']['approved_amount'] !== $h['refund_amount']) {
                        $this->inconsistent();
                    }
                    $current = $progress['current'];
                    $finance['paid'] = $current['paid_amount'];
                    $finance['remaining'] = $current['remaining_amount'];
                    $finance['effective_status'] = $current['status'];
                    $obligation = ['id' => $h['refund_obligation_id'], 'approved_amount' => $progress['creation']['approved_amount'],
                        'paid_amount' => $current['paid_amount'], 'remaining_amount' => $current['remaining_amount'],
                        'reserved_amount' => $current['reserved_amount'], 'available_amount' => $current['available_amount'],
                        'status' => $current['status'], 'version' => $current['version']];
                    foreach ($progress['payouts'] as $payout) {
                        $payouts[] = ['id' => $payout['id'], 'code' => $payout['code'], 'amount' => $payout['amount'], 'method' => $payout['method'],
                            'cashier' => $this->lookup($db, 'users', $payout['cashier_id'], ['id', 'name', 'username'], $lookups),
                            'paid_at' => $this->iso($payout['paid_at']), 'posted_at' => $this->iso($payout['posted_at']),
                            'delivery_reference' => $customers ? $payout['delivery_reference'] : null, 'remainder_reason' => $payout['remainder_reason'],
                            'cash_context' => $cash ? ['cash_session_id' => $payout['cash_session_id'], 'cash_event_id' => $payout['cash_event_id'],
                                'shift_id' => $payout['shift_id'], 'business_period_id' => $payout['business_period_id']] : null];
                    }
                    $manifest['refunds'][$h['refund_obligation_id']] = $progress;
                }
                $void = $source['kind'] === 'VOID' && (! $approved || ($finance['remaining'] !== null && BigInteger::of($finance['remaining'])->isPositive()));
                if ($sales && $approved) {
                    $quantity = [...$this->quantities->read($state, $db->getName()), 'basis' => 'FROZEN_FINANCIAL_PREFIX',
                        'caption' => 'Lũy kế tại mốc hồ sơ tài chính; không phải lượng lũy kế hiện tại.'];
                }
                $manifest['financial'][$h['id']] = $state->body;
            } else {
                if (! $sales) {
                    continue;
                }
                // STOCK_ONLY is the original return/void operating context,
                // not the original sale's payment basis: a legacy sale can be
                // returned under DEBT_FIRST in a later money-enabled shift.
                // Classifying
                // this known legacy stock flow never inspects a hidden policy
                // or uses absence of a private resolution as evidence.
                $shift = $this->lookup($db, 'shifts', $body['source_shift_id'], ['id', 'site_id', 'operating_mode'], $lookups);
                if ($shift === null || $shift['site_id'] !== $body['site_id'] || ! in_array($shift['operating_mode'], ['STOCK_ONLY', 'STOCK_AND_CASH'], true)) {
                    $this->inconsistent();
                }
                if ($source['kind'] === 'RETURN' && $shift['operating_mode'] === 'STOCK_ONLY') {
                    $legacy = $classified = true;
                } elseif ($payment && $shift['operating_mode'] === 'STOCK_AND_CASH' && $resolution === null) {
                    // The native money writer requires its atomic resolution.
                    $this->inconsistent();
                }
            }
            $customer = $customers && $sale['customer_id'] !== null
                ? $this->lookup($db, 'customers', $sale['customer_id'], ['id', 'code', 'name', 'type'], $lookups) : null;
            if ($customer !== null) {
                $customerKind = $customer['type'];
            }
            $id = $finance === null ? $source['id'] : $finance['resolution_id'];
            $code = $sales ? $original['code'] : $resolution->code;
            $occurredAt = $sales ? $body['source_posted_at'] : $resolution->created_at;
            if (! is_string($code) || $code === '' || ! is_string($occurredAt)) {
                $this->inconsistent();
            }
            $cases[] = ['id' => $id, 'kind' => $source['kind'], 'code' => $code,
                'occurred_at' => $this->iso($occurredAt), 'site' => $site, 'policy' => $policy,
                'return_value' => $finance['R'] ?? ($sales ? $body['return_value'] : null),
                'sales_available' => $sales, 'financial_available' => $finance !== null, 'customer_available' => $customers,
                'cash_available' => $cash, 'customer_kind' => $customerKind, 'customer' => $customer,
                'sale' => $sales ? ['id' => $sale['id'], 'code' => $sale['code']] : null,
                'source' => $sales ? ['id' => $source['id'], 'code' => $original['code'], 'reason' => $original['reason'], 'notes' => $original['notes'],
                    'posted_at' => $this->iso($body['source_posted_at']), 'posted_by' => $this->lookup($db, 'users', $body['source_posted_by'], ['id', 'name'], $lookups)] : null,
                'quantities' => $quantity, 'lines' => $sales ? $this->lines($db, $prefix, $source['kind'], $source['id'], $lookups) : [],
                'financial' => $finance, 'obligation' => $obligation, 'payouts' => $payouts,
                'original_sale' => $sales ? $this->originalSale($db, $prefix, $body['source_manifest']['anchor']['result']['posted_at'], $customers, $lookups) : null,
                'customer_ledger_url' => null, 'classification_available' => $classified, '_legacy' => $legacy, '_void' => $void,
                'semantics' => $finance === null ? ($legacy ? 'Hồ sơ kho cũ; chưa có số liệu tài chính được phép xác nhận.' : 'Chưa có quyền hoặc dữ liệu tài chính để phân loại đầy đủ.')
                    : ($policy === 'DEBT_FIRST' ? 'Cấn nợ theo quyết định gốc; đã chi/còn phải hoàn theo các phiếu chi đã ghi.' : 'Hồ sơ chia thủ công; không áp lại công thức cấn nợ trước.')];
            $manifest['stock'][$key] = $body;
        }
        usort($cases, static fn (array $a, array $b): int => strcmp($b['occurred_at'], $a['occurred_at']) ?: strcmp($b['id'], $a['id']));

        return ['cases' => $cases, 'manifest' => $manifest];
    }

    /**
     * @param  array<string,mixed>  $prefix
     * @param  array<string,mixed>  $original
     * @return array<string,string>
     */
    private function stockQuantities(array $prefix, array $original, string $kind): array
    {
        $received = BigDecimal::zero()->toScale(3);
        foreach ($prefix['returns'] as $row) {
            $received = $received->plus($row['total_qty']);
        }
        foreach ($prefix['corrections'] as $row) {
            if ($row['type'] === 'VOID') {
                $received = $received->plus($row['affected_qty']);
            }
        }

        return ['source_received_qty' => $kind === 'RETURN' ? $original['total_qty'] : $original['affected_qty'],
            'sale_received_qty' => (string) $received->toScale(3), 'sale_remaining_returnable_qty' => (string) BigDecimal::of($prefix['sale']['total_qty'])->minus($received)->toScale(3),
            'basis' => 'FROZEN_STOCK_PREFIX', 'caption' => 'Lũy kế tại mốc chứng từ gốc; không phải lượng lũy kế hiện tại.'];
    }

    /**
     * @param  array<string,mixed>  $prefix
     * @param  array<string,array<string,mixed>|null>  $lookups
     * @return list<array<string,mixed>>
     */
    private function lines(Connection $db, array $prefix, string $kind, string $id, array &$lookups): array
    {
        $result = [];
        foreach ($prefix[$kind === 'RETURN' ? 'return_lines' : 'correction_lines'] as $line) {
            if (($line[$kind === 'RETURN' ? 'sale_return_id' : 'sale_correction_id'] ?? null) !== $id) {
                continue;
            }
            $product = $this->lookup($db, 'products', $line['product_id'], ['id', 'code', 'name'], $lookups);
            $lot = $this->lookup($db, 'lots', $line['lot_id'], ['id', 'lot_code'], $lookups);
            if ($product === null || $lot === null) {
                $this->inconsistent();
            }
            $result[] = ['id' => $line['id'], 'line_no' => (int) $line['line_no'], 'sale_item_id' => $line['sale_item_id'],
                'lot_id' => $line['lot_id'], 'lot_code' => $lot['lot_code'], 'product' => $product, 'qty' => $line['qty'],
                'disposition' => $kind === 'RETURN' ? $line['disposition'] : 'VOID', 'condition' => $kind === 'RETURN' ? $line['condition'] : 'SELLABLE',
                'allocated_return_amount' => $kind === 'RETURN' ? $line['allocated_return_amount'] : $line['allocated_original_amount'],
                'effective_return_amount' => $kind === 'RETURN' ? $line['effective_return_amount'] : $line['effective_void_amount'],
                'linked_revenue_delta' => $kind === 'RETURN' ? $line['linked_revenue_delta'] : $line['linked_void_delta'], 'notes' => $line['notes'] ?? null];
        }
        usort($result, static fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);

        return $result;
    }

    /**
     * @param  array<string,mixed>  $prefix
     * @param  array<string,array<string,mixed>|null>  $lookups
     * @return array<string,mixed>
     */
    private function originalSale(Connection $db, array $prefix, string $postedAt, bool $customers, array &$lookups): array
    {
        $sale = $prefix['sale'];
        $items = [];
        foreach ($prefix['items'] as $item) {
            $product = $this->lookup($db, 'products', $item['product_id'], ['id', 'code', 'name'], $lookups);
            $lot = $this->lookup($db, 'lots', $item['lot_id'], ['id', 'lot_code'], $lookups);
            if ($product === null || $lot === null) {
                $this->inconsistent();
            }
            $items[] = ['id' => $item['id'], 'line_no' => (int) $item['line_no'], 'product' => $product, 'lot_id' => $item['lot_id'],
                'lot_code' => $lot['lot_code'], 'qty' => $item['qty'], 'unit_price' => $item['unit_price'], 'line_amount' => $item['line_amount']];
        }
        usort($items, static fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);

        return ['id' => $sale['id'], 'code' => $sale['code'], 'site_id' => $sale['site_id'], 'sale_kind' => $sale['sale_kind'],
            'posted_at' => $this->iso($postedAt), 'total_qty' => $sale['total_qty'], 'total_amount' => $sale['total_amount'],
            'customer_available' => $customers, 'customer' => $customers && $sale['customer_id'] !== null
                ? $this->lookup($db, 'customers', $sale['customer_id'], ['id', 'code', 'name', 'type'], $lookups) : null, 'items' => $items];
    }

    /** @param list<string> $siteIds */
    private function preflight(Connection $db, array $siteIds): void
    {
        foreach (['payment_receipts', 'sale_settlement_snapshots', 'settlement_corrections', 'settlement_correction_roots', 'settlement_correction_segments',
            'settlement_correction_postings', 'settlement_correction_account_effects', 'correction_refund_sources', 'refund_obligations', 'refund_payout_intents',
            'refund_payouts', 'return_financial_resolutions', 'cash_sessions', 'cash_sources', 'cash_source_uses', 'cash_events', 'cash_counts', 'cash_fund_movements',
            'cash_handovers', 'cash_handover_lines', 'cash_handover_receipts', 'cash_handover_resolutions', 'receivable_entries', 'customer_site_accounts',
            'opening_receivables', 'receivable_adjustments', 'receivable_cutover_batches', 'customer_financial_provenance',
            'sales', 'sale_returns', 'sale_corrections', 'shifts', 'stock_counts', 'shift_close_snapshots', 'request_results', 'stock_movements', 'waste_documents'] as $table) {
            $this->bound($db, $db->table($table)->whereIn('site_id', $siteIds));
        }
        foreach (['receipt_components' => ['receipt_id', 'payment_receipts'], 'sale_items' => ['sale_id', 'sales'], 'sale_groups' => ['sale_id', 'sales'],
            'sale_return_lines' => ['sale_return_id', 'sale_returns'], 'sale_correction_lines' => ['sale_correction_id', 'sale_corrections'],
            'stock_count_lines' => ['stock_count_id', 'stock_counts'], 'waste_document_lines' => ['waste_document_id', 'waste_documents']] as $table => [$column, $parent]) {
            $this->bound($db, $db->table($table)->whereIn($column, $db->table($parent)->select('id')->whereIn('site_id', $siteIds)));
        }
        $this->bound($db, $db->table('stock_events')->whereIn('id', $db->table('stock_movements')->select('event_id')->whereIn('site_id', $siteIds)));
    }

    private function bound(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->reorder()->select('id')->limit(self::LIMIT + 1), 'return_source_limit')->count() > self::LIMIT) {
            $this->limited();
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string,array<string,mixed>|null>  $cache
     * @return array<string,mixed>|null
     */
    private function lookup(Connection $db, string $table, string $id, array $columns, array &$cache): ?array
    {
        $key = $table.'|'.$id.'|'.implode(',', $columns);
        if (! array_key_exists($key, $cache)) {
            $row = $db->table($table)->where('id', $id)->first($columns);
            if ($row === null) {
                $cache[$key] = null;
            } else {
                $projected = [];
                foreach ($columns as $column) {
                    $projected[$column] = $row->{$column};
                }
                $cache[$key] = $projected;
            }
        }

        return $cache[$key];
    }

    private function iso(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    private function limited(): never
    {
        throw new DomainError('RETURN_REVIEW_SOURCE_LIMIT', 'Nguồn trả hàng vượt giới hạn 20.000 bản ghi; hãy chọn một sạp để thu hẹp phạm vi.', 422);
    }

    private function inconsistent(): never
    {
        throw new DomainError('RETURN_REVIEW_SOURCE_INCONSISTENT', 'Chứng từ trả hàng, cấn nợ hoặc lịch sử hoàn tiền chưa khớp nguồn đã ghi.', 409);
    }
}

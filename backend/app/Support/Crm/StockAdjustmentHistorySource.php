<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Errors\DomainError;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use OverflowException;
use stdClass;

/** Immutable posting evidence, authorized by document site rather than the viewer being its creator. */
final readonly class StockAdjustmentHistorySource
{
    public const int LIMIT = 20000;

    private const string OPERATION = 'inventory.admin-adjustment.post';

    public function __construct(private CanonicalPayload $canonical) {}

    /** @param list<string> $siteIds
     * @return array{documents:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, array $siteIds, string $kind, ?string $onlyId = null): array
    {
        $query = $db->table('admin_stock_adjustments as adjustment')->whereIn('adjustment.site_id', $siteIds)
            ->when($onlyId !== null, static fn (Builder $q): Builder => $q->where('adjustment.id', $onlyId));
        if (in_array($kind, ['decrease', 'increase'], true)) {
            $query->whereExists(static fn (Builder $q): Builder => $q->selectRaw('1')->from('admin_stock_adjustment_lines as line')
                ->whereColumn('line.admin_stock_adjustment_id', 'adjustment.id')->where('line.qty_delta', $kind === 'decrease' ? '<' : '>', '0.000'));
        } elseif ($kind === 'reference') {
            $query->whereNotNull('adjustment.reference_adjustment_id');
        }
        $this->bounded($db, clone $query);
        $matched = $query->orderByDesc('adjustment.posted_at')->orderByDesc('adjustment.id')->get(['adjustment.*'])->all();
        $matchedIds = array_map(static fn (stdClass $row): string => (string) $row->id, $matched);
        $parentIds = array_values(array_filter(array_map(static fn (stdClass $row): ?string => $row->reference_adjustment_id, $matched)));
        // Linked documents are also native posted documents in the same read
        // scope. Prove them before presenting their reference code; no creator
        // current-role check is relevant to historical reading.
        $linkedQuery = $db->table('admin_stock_adjustments')->whereIn('site_id', $siteIds)->where(static fn (Builder $q): Builder => $q->whereIn('id', $parentIds)->orWhereIn('reference_adjustment_id', $matchedIds));
        $this->bounded($db, clone $linkedQuery);
        $headers = [];
        foreach ([...$matched, ...$linkedQuery->orderBy('id')->get()->all()] as $row) {
            $headers[$row->id] = $row;
        }
        if (count($headers) > self::LIMIT) {
            $this->limited();
        }
        $ids = array_keys($headers);
        $lines = $this->rows($db, $db->table('admin_stock_adjustment_lines')->whereIn('admin_stock_adjustment_id', $ids)->orderBy('admin_stock_adjustment_id')->orderBy('line_no'));
        $claims = $this->rows($db, $db->table('request_results')->where('operation', self::OPERATION)->whereIn('site_id', $siteIds)->whereIn('result_reference', $ids)->orderBy('id'));
        $audits = $this->rows($db, $db->table('audit_logs')->where('operation', self::OPERATION)->whereIn('site_id', $siteIds)->whereIn('document_id', $ids)->orderBy('id'));
        $events = $this->rows($db, $db->table('stock_events')->where('source_document_type', 'ADMIN_STOCK_ADJUSTMENT')->whereIn('source_document_id', $ids)->orderBy('id'));
        $eventIds = array_map(static fn (stdClass $row): string => (string) $row->id, $events);
        $movements = $this->rows($db, $db->table('stock_movements')->whereIn('event_id', $eventIds)->orderBy('event_id')->orderBy('line_no'));
        $lotIds = array_values(array_unique(array_map(static fn (stdClass $row): string => (string) $row->lot_id, $lines)));
        $productIds = array_values(array_unique(array_map(static fn (stdClass $row): string => (string) $row->product_id, $lines)));
        $locationIds = array_values(array_unique(array_map(static fn (stdClass $row): string => (string) $row->location_id, $movements)));
        $actorIds = array_values(array_unique(array_map(static fn (stdClass $row): string => (string) $row->posted_by, array_values($headers))));
        $reasonIds = array_values(array_unique(array_filter(array_map(static fn (stdClass $row): ?string => $row->reason_id, array_values($headers)))));
        $referenceIds = array_values(array_unique(array_filter(array_map(static fn (stdClass $row): ?string => $row->reference_adjustment_id, array_values($headers)))));
        $lots = $this->keyed($this->rows($db, $db->table('lots')->whereIn('id', $lotIds)->orderBy('id'), ['id', 'product_id', 'lot_code']), 'id');
        $products = $this->keyed($this->rows($db, $db->table('products')->whereIn('id', $productIds)->orderBy('id'), ['id', 'code', 'name']), 'id');
        $locations = $this->keyed($this->rows($db, $db->table('stock_locations')->whereIn('id', $locationIds)->orderBy('id'), ['id', 'type', 'site_id']), 'id');
        $actors = $this->keyed($this->rows($db, $db->table('users')->whereIn('id', $actorIds)->orderBy('id'), ['id', 'name', 'username']), 'id');
        $reasons = $this->keyed($this->rows($db, $db->table('reasons')->whereIn('id', $reasonIds)->orderBy('id'), ['id', 'code', 'name']), 'id');
        $sites = $this->keyed($this->rows($db, $db->table('sites')->whereIn('id', $siteIds)->orderBy('id'), ['id', 'code', 'name']), 'id');
        $referenceRows = $this->keyed($this->rows($db, $db->table('admin_stock_adjustments')->whereIn('site_id', $siteIds)->whereIn('id', $referenceIds)->orderBy('id'), ['id', 'code', 'site_id']), 'id');
        $linesByDoc = $this->grouped($lines, 'admin_stock_adjustment_id');
        $claimsByDoc = $this->grouped($claims, 'result_reference');
        $auditsByDoc = $this->grouped($audits, 'document_id');
        $eventsByDoc = $this->grouped($events, 'source_document_id');
        $movesByEvent = $this->grouped($movements, 'event_id');
        $projected = [];
        foreach ($headers as $id => $doc) {
            $docLines = $linesByDoc[$id] ?? [];
            $docClaims = $claimsByDoc[$id] ?? [];
            $docAudits = $auditsByDoc[$id] ?? [];
            $docEvents = $eventsByDoc[$id] ?? [];
            if (! Str::isUuid($id) || ! Str::isUuid($doc->site_id) || ! Str::isUuid($doc->posted_by)
                || $doc->status !== 'POSTED' || (int) $doc->version !== 1 || ! isset($sites[$doc->site_id], $actors[$doc->posted_by])
                || ! is_string($doc->code) || ! preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,59}\z/D', $doc->code)
                || count($docLines) < 1 || count($docLines) > 200 || count($docClaims) !== 1 || count($docAudits) !== 2 || count($docEvents) !== 1) {
                $this->inconsistent();
            }
            $claim = $docClaims[0];
            $event = $docEvents[0];
            if ($claim->actor_user_id !== $doc->posted_by || $claim->site_id !== $doc->site_id || $claim->posted_at === null
                || ! preg_match('/\A[0-9a-f]{64}\z/D', $claim->payload_hash) || ! preg_match('/\A[\x21-\x7e]{1,128}\z/D', $claim->request_key)
                || ! Str::isUuid($event->id) || $event->type !== 'ADMIN_STOCK_ADJUSTMENT' || $event->actor_id !== $doc->posted_by
                || $event->idempotency_key !== hash('sha256', 'ADMIN_STOCK_ADJUSTMENT|'.$claim->request_key)) {
                $this->inconsistent();
            }
            self::instant($claim->posted_at);
            self::instant($event->posted_at);
            $original = $publicLines = [];
            $before = $delta = $after = BigDecimal::zero()->toScale(3);
            $seen = [];
            foreach ($docLines as $index => $line) {
                $lot = $lots[$line->lot_id] ?? null;
                $product = $products[$line->product_id] ?? null;
                if (! Str::isUuid($line->id) || ! Str::isUuid($line->lot_id) || ! Str::isUuid($line->product_id)
                    || $line->site_id !== $doc->site_id || (int) $line->line_no !== $index + 1 || $lot === null || $product === null || $lot->product_id !== $line->product_id
                    || ! in_array($line->condition, ['SELLABLE', 'HOLD'], true) || (int) $line->lot_balance_version_before < 0
                    || ! $this->nullableText($line->source_basis, 500) || ! $this->nullableText($line->notes, 1000)) {
                    $this->inconsistent();
                }
                $key = $line->lot_id.'|'.$line->condition;
                if (isset($seen[$key])) {
                    $this->inconsistent();
                }
                $seen[$key] = true;
                try {
                    $lineBefore = Quantity::of($line->qty_before);
                    $lineDelta = Quantity::of($line->qty_delta);
                    $lineAfter = Quantity::of($line->qty_after);
                    if ($lineBefore->isNegative() || $lineAfter->isNegative() || $lineDelta->isZero()
                        || $lineBefore->plus($lineDelta)->compareTo($lineAfter) !== 0 || ($lineDelta->isPositive() && $line->source_basis === null)) {
                        $this->inconsistent();
                    }
                } catch (InvalidArgumentException|OverflowException) {
                    $this->inconsistent();
                }
                $originalLine = ['line_no' => (int) $line->line_no, 'lot_id' => $line->lot_id, 'product_id' => $line->product_id, 'condition' => $line->condition,
                    'qty_before' => $lineBefore->toString(), 'qty_delta' => $lineDelta->toString(), 'qty_after' => $lineAfter->toString(),
                    'lot_balance_version_before' => (int) $line->lot_balance_version_before, 'source_basis' => $line->source_basis, 'notes' => $line->notes];
                $original[] = $originalLine;
                $publicLines[] = ['id' => $line->id, 'line_no' => $originalLine['line_no'], 'lot_id' => $line->lot_id, 'lot_code' => $lot->lot_code,
                    'product' => (array) $product, 'condition' => $line->condition, 'qty_before' => $originalLine['qty_before'],
                    'qty_delta' => $originalLine['qty_delta'], 'qty_after' => $originalLine['qty_after'],
                    'lot_balance_version_before' => $originalLine['lot_balance_version_before'], 'source_basis' => $line->source_basis, 'notes' => $line->notes];
                $before = $before->plus($originalLine['qty_before']);
                $delta = $delta->plus($originalLine['qty_delta']);
                $after = $after->plus($originalLine['qty_after']);
            }
            $expected = ['document_id' => $id, 'code' => $doc->code, 'site_id' => $doc->site_id, 'status' => 'POSTED', 'version' => 1,
                'reference_adjustment_id' => $doc->reference_adjustment_id, 'stock_event_id' => $event->id,
                'posted_by' => $doc->posted_by, 'posted_at' => self::instant($doc->posted_at), 'lines' => $original];
            if (! $this->same($this->json($claim->result_payload), $expected)) {
                $this->inconsistent();
            }
            $actions = [];
            foreach ($docAudits as $audit) {
                self::instant($audit->recorded_at);
                if ($audit->actor_user_id !== $doc->posted_by || $audit->site_id !== $doc->site_id || $audit->request_key !== $claim->request_key
                    || isset($actions[$audit->action]) || ! $this->same($this->json($audit->before_data), [])) {
                    $this->inconsistent();
                }
                $actions[$audit->action] = $this->json($audit->after_data);
            }
            if (! $this->same($actions[self::OPERATION] ?? null, $expected)
                || ! $this->same($actions['command.completed'] ?? null, ['document_id' => $id])) {
                $this->inconsistent();
            }
            $docMoves = $movesByEvent[$event->id] ?? [];
            if (count($docMoves) !== count($original)) {
                $this->inconsistent();
            }
            $publicMoves = [];
            foreach ($docMoves as $index => $movement) {
                $line = $original[$index];
                $location = $locations[$movement->location_id] ?? null;
                if ((int) $movement->line_no !== $line['line_no'] || $movement->event_type !== 'ADMIN_STOCK_ADJUSTMENT'
                    || $movement->site_id !== $doc->site_id || $movement->location_type !== 'SITE' || $location === null
                    || $location->type !== 'SITE' || $location->site_id !== $doc->site_id || $movement->lot_id !== $line['lot_id']
                    || $movement->condition !== $line['condition'] || $movement->qty_delta !== $line['qty_delta']
                    || $movement->shift_id !== null || $movement->business_period_id !== null) {
                    $this->inconsistent();
                }
                $publicMoves[] = ['id' => $movement->id, 'event_id' => $event->id, 'line_no' => $line['line_no'], 'site_id' => $doc->site_id,
                    'location_id' => $movement->location_id, 'location_type' => 'SITE', 'lot_id' => $line['lot_id'], 'condition' => $line['condition'],
                    'qty_delta' => $line['qty_delta'], 'event_type' => 'ADMIN_STOCK_ADJUSTMENT', 'shift_id' => null, 'business_period_id' => null];
            }
            $reference = null;
            if ($doc->reference_adjustment_id !== null) {
                $parent = $referenceRows[$doc->reference_adjustment_id] ?? null;
                if ($parent === null || $parent->site_id !== $doc->site_id) {
                    $this->inconsistent();
                }
                $reference = ['id' => $parent->id, 'code' => $parent->code];
            }
            $reason = $doc->reason_id === null ? null : ($reasons[$doc->reason_id] ?? null);
            if ($doc->reason_id !== null && $reason === null) {
                $this->inconsistent();
            }
            $projected[$id] = ['id' => $id, 'code' => $doc->code, 'site_id' => $doc->site_id, 'site' => (array) $sites[$doc->site_id],
                'reason_id' => $doc->reason_id, 'reason' => $reason === null ? null : ['id' => $reason->id, 'code' => $reason->code, 'name' => $reason->name],
                'reason_text' => $doc->reason_text, 'notes' => $doc->notes, 'reference_adjustment_id' => $doc->reference_adjustment_id,
                'reference' => $reference, 'referenced_by' => [], 'status' => 'POSTED', 'version' => 1,
                'posted_by' => (array) $actors[$doc->posted_by], 'posted_at' => $expected['posted_at'], 'lines' => $publicLines,
                'summary' => ['qty_before' => (string) $before->toScale(3), 'qty_delta' => (string) $delta->toScale(3), 'qty_after' => (string) $after->toScale(3)],
                'stock_event_id' => $event->id, 'movements' => $publicMoves];
        }
        $children = [];
        foreach ($headers as $other) {
            if ($other->reference_adjustment_id !== null) {
                $children[$other->reference_adjustment_id][] = $other;
            }
        }
        foreach ($projected as $id => &$doc) {
            foreach ($children[$id] ?? [] as $other) {
                if ($other->site_id !== $doc['site_id']) {
                    $this->inconsistent();
                }
                $doc['referenced_by'][] = ['id' => $other->id, 'code' => $other->code];
            }
            usort($doc['referenced_by'], static fn (array $a, array $b): int => $a['id'] <=> $b['id']);
        }
        unset($doc);

        return ['documents' => array_values(array_map(static fn (string $id): array => $projected[$id], $matchedIds)),
            'manifest' => ['claims' => array_map(static fn (stdClass $row): array => (array) $row, $claims),
                'audits' => array_map(static fn (stdClass $row): array => (array) $row, $audits),
                'events' => array_map(static fn (stdClass $row): array => (array) $row, $events),
                'documents' => array_values($projected)]];
    }

    /**
     * @param  list<string>  $columns
     * @return list<stdClass>
     */
    private function rows(Connection $db, Builder $query, array $columns = ['*']): array
    {
        $this->bounded($db, clone $query);

        return array_values($query->get($columns)->all());
    }

    private function bounded(Connection $db, Builder $query): void
    {
        if ($db->query()->fromSub($query->reorder()->selectRaw('1 as history_row')->limit(self::LIMIT + 1), 'history_row_limit')->count() > self::LIMIT) {
            $this->limited();
        }
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array<string,stdClass>
     */
    private function keyed(array $rows, string $field): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[$row->{$field}] = $row;
        }

        return $result;
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array<string,list<stdClass>>
     */
    private function grouped(array $rows, string $field): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[$row->{$field}][] = $row;
        }

        return $result;
    }

    private function json(?string $value): mixed
    {
        try {
            return $value === null ? null : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->inconsistent();
        }
    }

    /** @param array<array-key,mixed> $expected */
    private function same(mixed $value, array $expected): bool
    {
        try {
            return is_array($value) && $this->canonical->hash($value) === $this->canonical->hash($expected);
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }
    }

    private function nullableText(?string $value, int $max): bool
    {
        return $value === null || (trim($value) === $value && $value !== '' && mb_strlen($value) <= $max);
    }

    private static function instant(string $value): string
    {
        if (! preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2})(?:\.([0-9]{1,6}))?\z/D', $value, $parts)
            || str_starts_with($value, '0000-')) {
            throw new DomainError('STOCK_ADJUSTMENT_HISTORY_SOURCE_INCONSISTENT', 'Mốc thời gian của chứng từ điều chỉnh không hợp lệ.', 409);
        }
        $normalized = $parts[1].'.'.str_pad($parts[2] ?? '', 6, '0');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $normalized, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] !== 0 || $errors['error_count'] !== 0))
            || $date->format('Y-m-d H:i:s.u') !== $normalized) {
            throw new DomainError('STOCK_ADJUSTMENT_HISTORY_SOURCE_INCONSISTENT', 'Mốc thời gian của chứng từ điều chỉnh không hợp lệ.', 409);
        }

        return $date->format('Y-m-d\TH:i:s.u\Z');
    }

    private function limited(): never
    {
        throw new DomainError('STOCK_ADJUSTMENT_HISTORY_SOURCE_LIMIT', 'Lịch sử điều chỉnh vượt giới hạn 20.000 bản ghi nguồn; hãy thu hẹp sạp hoặc loại phiếu.', 422);
    }

    private function inconsistent(): never
    {
        throw new DomainError('STOCK_ADJUSTMENT_HISTORY_SOURCE_INCONSISTENT', 'Chứng từ điều chỉnh chưa khớp đầy đủ với kết quả, audit và sổ kho gốc.', 409);
    }
}

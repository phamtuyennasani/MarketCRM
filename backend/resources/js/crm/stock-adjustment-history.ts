import { planUuid } from './plan-create';
import { adjustmentDisplay, adjustmentUnits, restoreAdjustmentCommand, type AdjustmentCommand, type AdjustmentCondition } from './stock-adjustment';
import type { Data, Option } from './types';
export type AdjustmentHistoryKind = 'all' | 'decrease' | 'increase' | 'reference';
export type AdjustmentHistoryFilters = { site_id: string | null; kind: AdjustmentHistoryKind; page: number; selected_id: string | null };
export type AdjustmentHistoryLine = { id: string; line_no: number; lot_id: string; lot_code: string; product: { id: string; code: string; name: string }; condition: AdjustmentCondition; qty_before: string; qty_delta: string; qty_after: string; lot_balance_version_before: number; source_basis: string | null; notes: string | null };
export type AdjustmentHistoryDoc = {
    id: string; code: string; site_id: string; site: { id: string; code: string; name: string }; reason_id: string | null; reason: { id: string; code: string; name: string } | null; reason_text: string; notes: string | null;
    reference_adjustment_id: string | null; reference: { id: string; code: string } | null; referenced_by: { id: string; code: string }[]; status: 'POSTED'; version: 1;
    posted_by: { id: string; name: string; username?: string | null } | null; posted_at: string; stock_event_id: string;
    lines: AdjustmentHistoryLine[]; summary: { qty_before: string; qty_delta: string; qty_after: string };
    movements: { id: string; event_id: string; line_no: number; site_id: string; location_id: string; location_type: string; lot_id: string; condition: AdjustmentCondition; qty_delta: string; event_type: string; shift_id: null; business_period_id: null }[];
    ledger_url?: string | null; reference_url?: string | null;
};
export type AdjustmentHistoryData = { as_of: string; filters: AdjustmentHistoryFilters; scope: { site_ids: string[]; selected_site: Option | null; label: string }; records: { rows: AdjustmentHistoryDoc[]; pagination: { page: number; last_page: number; total: number; per_page: 2 } }; detail: AdjustmentHistoryDoc | null; source_fingerprint: string; create_url: string | null };
export function historyQuantity(value: unknown, signed = false): string { const text = adjustmentDisplay(value); if (text === '—') return text; return (signed && (adjustmentUnits(value) ?? 0n) > 0n ? '+' : '') + text + ' kg'; }
export function historyTone(value: unknown): string { const units = adjustmentUnits(value); return units === null || units === 0n ? '' : units < 0n ? 'is-negative' : 'is-positive'; }
function record(value: unknown): value is Data { return value !== null && typeof value === 'object' && !Array.isArray(value); }
function localUrl(value: unknown): URL | null { if (typeof value !== 'string' || !value.startsWith('/crm/')) return null; try { const url = new URL(value, 'https://crm.invalid'); return url.origin === 'https://crm.invalid' ? url : null; } catch { return null; } }
export function historyCreateHref(value: unknown): string { return value === '/crm/stock-adjustments/create' ? value : ''; }
export function historyLedgerHref(value: unknown, id: string, site: string): string { const url = localUrl(value); return url && planUuid(id) && planUuid(site) && url.pathname === '/crm/inventory' && url.hash === '#st-stock-linked-adjustment' && [...url.searchParams].length === 2 && url.searchParams.get('site_id') === site && url.searchParams.get('linked_adjustment_id') === id ? url.pathname + url.search + url.hash : ''; }
export function historyReferenceHref(value: unknown, id: string, site: string): string { const url = localUrl(value); return url && planUuid(id) && planUuid(site) && url.pathname === '/crm/stock-adjustments/create' && !url.hash && [...url.searchParams].length === 2 && url.searchParams.get('reference_adjustment_id') === id && url.searchParams.get('site_id') === site ? url.pathname + url.search : ''; }
export function readAdjustmentJournal(raw: string | null, actor: string): { command: AdjustmentCommand | null; malformed: boolean } {
    if (!raw) return { command: null, malformed: false };
    try { const value: unknown = JSON.parse(raw); if (!record(value) || Object.keys(value).length !== 3 || !['schema', 'owner', 'command'].every(key => Object.hasOwn(value, key)) || value.schema !== 1 || value.owner !== actor) return { command: null, malformed: true }; const command = restoreAdjustmentCommand(value.command, actor); return { command, malformed: command === null }; }
    catch { return { command: null, malformed: true }; }
}
export function sameAdjustmentJournal(raw: string | null, actor: string, original: AdjustmentCommand): boolean { const current = readAdjustmentJournal(raw, actor).command; return !!current && current.request_key === original.request_key && current.operation === original.operation && JSON.stringify(current.payload) === JSON.stringify(original.payload); }
export function validHistoryData(value: unknown): value is AdjustmentHistoryData {
    if (!record(value) || !record(value.filters) || !['all', 'decrease', 'increase', 'reference'].includes(String(value.filters.kind)) || !record(value.scope) || !Array.isArray(value.scope.site_ids) || !record(value.records) || !Array.isArray(value.records.rows) || !record(value.records.pagination) || value.records.pagination.per_page !== 2 || !Number.isSafeInteger(value.records.pagination.page) || Number(value.records.pagination.page) < 1 || typeof value.source_fingerprint !== 'string' || !value.source_fingerprint || ![null, '/crm/stock-adjustments/create'].includes(value.create_url as string | null)) return false;
    const documents = [...value.records.rows, ...(value.detail === null ? [] : [value.detail])];
    return documents.every(doc => record(doc) && planUuid(doc.id) && typeof doc.code === 'string' && record(doc.site) && planUuid(doc.site.id) && Array.isArray(doc.lines) && doc.lines.length > 0 && record(doc.summary) && ['qty_before', 'qty_delta', 'qty_after'].every(key => adjustmentUnits((doc.summary as Data)[key]) !== null) && doc.lines.every((line: unknown) => record(line) && planUuid(line.lot_id) && typeof line.lot_code === 'string' && record(line.product) && typeof line.product.name === 'string' && ['SELLABLE', 'HOLD'].includes(String(line.condition)) && ['qty_before', 'qty_delta', 'qty_after'].every(key => adjustmentUnits(line[key]) !== null)));
}

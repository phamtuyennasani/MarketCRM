import type { DashboardOption } from './dashboard';
import type { Data } from './types';

export type LotPricingStatus = 'PENDING' | 'ALL';
export type LotPricingFilters = {
    site_id: string | null; supplier_id: string | null; status: LotPricingStatus;
    include_sold_out: boolean; page: number; history_page: number;
};
export type LotPricingSite = { id: string; code: string; name: string };
export type LotPricingPagination = { page: number; last_page: number; total: number; per_page: number };
export type LotPricingRow = {
    id: string; lot_code: string; version: number;
    site: LotPricingSite | null; sites: LotPricingSite[]; requires_site: boolean;
    product: { id: string; code: string; name: string };
    supplier_available: boolean; supplier: { id: string; code: string; name: string } | null;
    stock_available: boolean; received_qty: string | null; stock_qty: string | null;
    cost_status: 'PENDING' | 'KNOWN'; unit_cost: string | null; cost_available: boolean;
    cost_version: { id: string; version: number; recorded_at: string; source_kind: string } | null;
    valuation_status: 'PENDING' | 'RUNNING' | 'FAILED' | 'COMPLETED' | null;
    sale_price: { available: boolean; current: { id: string; suggested_price: string; version: number; effective_at: string; source_kind: string } | null };
    missing_cost: boolean; missing_sale_price: boolean; pricing_pending: boolean; overdue: boolean; cost_due_date: string | null;
    permissions: { cost: boolean; sale: boolean };
};
export type LotPricingHistory = {
    id: string; kind: 'COST' | 'SALE'; lot_id: string; lot_code: string;
    actor: { name: string; username?: string | null } | null; occurred_at: string;
    before_price: string | null; before_available: boolean; after_price: string | null; available: boolean; reason: string | null;
    site: LotPricingSite | null; version: number; source_kind: string;
};
export type LotPricingData = {
    captured_at: string; basis: 'CURRENT_STATE'; filters: LotPricingFilters;
    selected_site: DashboardOption | null; selected_supplier: DashboardOption | null;
    summary: { available: boolean; pending_count: number | null; overdue_count: number | null; all_count: number | null };
    rows: { data: LotPricingRow[]; pagination: LotPricingPagination };
    history: { data: LotPricingHistory[]; pagination: LotPricingPagination };
    scope: { site_ids: string[]; costs_available: boolean; stock_available: boolean; suppliers_available: boolean; can_filter_sold_out: boolean };
    source_fingerprint: string;
};
export type LotPricingDraft = { row: LotPricingRow; cost: string; sale: string; reason: string; context?: LotPricingFilters };
export type LotPriceChange = {
    id: string; draft_key: string; lot_id: string; lot_code: string; site_id: string; site_name: string;
    kind: 'COST' | 'SALE'; before: string | null; after: string; reason: string;
    request_key: string; body: Data; state: 'ready' | 'saving' | 'success' | 'error' | 'unknown';
    failure: string; code: string; result?: Data; lookup_checked?: boolean;
};

/** Server DECIMAL(18,4), independent of the Vietnamese input grammar. */
export function canonicalPrice(value: string): string | null {
    const text = value.trim();
    if (!/^\d+(?:\.\d{1,4})?$/.test(text)) return null;
    const [rawWhole = '', rawFraction = ''] = text.split('.');
    const whole = rawWhole.replace(/^0+(?=\d)/, '');
    if (whole.length > 14) return null;
    const fraction = rawFraction.replace(/0+$/, '');
    return whole + (fraction ? '.' + fraction : '');
}
/** Dots group thousands; one comma introduces up to four decimal digits. */
export function parsePriceInput(value: string): string | null {
    const text = value.trim();
    if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,4})?$/.test(text)) return null;
    const [whole = '', fraction] = text.split(',');
    return canonicalPrice(whole.replaceAll('.', '') + (fraction === undefined ? '' : '.' + fraction));
}
export function priceInput(value: string | null): string {
    if (value === null) return '';
    const canonical = canonicalPrice(value);
    if (canonical === null) return value;
    const [whole = '', fraction] = canonical.split('.');
    return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction ? ',' + fraction : '');
}
export function priceChanged(value: string, before: string | null): boolean {
    if (value.trim() === '') return before !== null;
    const current = parsePriceInput(value);
    return current === null || current !== (before === null ? null : canonicalPrice(before));
}
export function draftKey(row: LotPricingRow): string { return row.id + '|' + (row.site?.id ?? 'scope'); }
export function makePriceDraft(row: LotPricingRow): LotPricingDraft {
    return { row, cost: priceInput(row.unit_cost), sale: priceInput(row.sale_price.current?.suggested_price ?? null), reason: '' };
}

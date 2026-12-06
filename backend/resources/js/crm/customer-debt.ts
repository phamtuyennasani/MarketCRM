import type { Option } from './types';

export type CustomerDebtFilters = { search: string; site_id: string | null; page: number; customer_id: string | null };
export type CustomerDebtPagination = { page: number; last_page: number; total: number; per_page: number };
export type CustomerDebtRow = {
    id: string; code: string; name: string; phone: string | null; is_active: boolean; version: number;
    debt_available: boolean; current_debt: string | null; credit_limit: string | null; credit_usage_pct: string | null; site_labels: string[];
};
export type CustomerDebtAmounts = {
    opening_amount: string | null; purchase_amount: string | null; paid_at_sale_amount: string | null;
    collection_amount: string | null; return_adjustment_amount: string | null; current_debt: string | null;
};
export type CustomerDebtSiteRow = CustomerDebtAmounts & {
    site_id: string; site_code: string; site_name: string; account_id: string | null; initialization_status: string;
    available: boolean; flows_available: boolean; credit_limit: string | null;
};
export type CustomerDebtMetric = { available: boolean; amount: string | null; caption: string };
export type CustomerDebtData = {
    as_of: string; captured_at: string; basis: 'PROVEN_RECEIVABLE_PREFIX_AT_AS_OF'; filters: CustomerDebtFilters; source_fingerprint: string;
    capabilities: { manage: boolean };
    scope: { site_ids: string[]; financial: boolean; label: string; selected_site: Option | null };
    period: { available: boolean; reason: string | null; id: string | null; code: string | null; label: string | null; start_date: string | null; end_date: string | null };
    summary: {
        current_debt: CustomerDebtMetric;
        deferred_purchases: CustomerDebtMetric & { purchase_count: number | null };
        repayment_and_returns: CustomerDebtMetric & { collection_amount: string | null; return_offset_amount: string | null };
        credit_warnings: { available: boolean; count: number | null; caption: string };
    };
    customers: { rows: CustomerDebtRow[]; pagination: CustomerDebtPagination };
    selected_customer_id: string | null;
    profile: { customer: CustomerDebtRow | null; rows: CustomerDebtSiteRow[]; total: CustomerDebtAmounts & { available: boolean; flows_available: boolean } };
    semantics: { debt: string; period: string; purchases: string; collection: string; return_adjustment: string; limits: string };
};

/** Compact display only; exact DECIMAL money stays available in the cell title. */
export function compactDebtFlow(value: string | null, forceMillions = false): string {
    if (value === null || !/^-?\d+(?:\.\d{1,2})?$/.test(value)) return '—';
    const negative = value.startsWith('-'), unsigned = negative ? value.slice(1) : value;
    const [whole = '', fraction = ''] = unsigned.split('.');
    const cents = BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
    if (!forceMillions && cents < 100000n) {
        const digits = fraction.replace(/0+$/, '');
        return (negative && cents !== 0n ? '-' : '') + whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (digits ? ',' + digits : '') + 'đ';
    }
    const millions = forceMillions || cents >= 100000000n, unit = millions ? 100000000n : 100000n;
    const tenths = (cents * 10n + unit / 2n) / unit, decimal = tenths % 10n;
    return (negative && tenths !== 0n ? '-' : '') + (tenths / 10n).toString() + (millions || decimal ? ',' + decimal.toString() : '') + (millions ? 'tr' : 'k');
}

/** Keep the purchase / checkout pair in millions when either leg uses millions. */
export function compactDebtPurchasePair(purchase: string | null, paid: string | null): string {
    const millions = [purchase, paid].some(value => value !== null && /^-?\d+(?:\.\d{1,2})?$/.test(value)
        && BigInt(value.replace(/^-/, '').split('.')[0] ?? '0') >= 1000000n);
    return `${compactDebtFlow(purchase, millions)} / ${compactDebtFlow(paid, millions)}`;
}

/** Presentation of an explicitly provided percentage, without calculating a limit. */
export function isCreditUsageWarning(value: string | null): boolean {
    if (value === null || !/^\d+(?:\.\d+)?$/.test(value)) return false;
    const [whole = '', fraction = ''] = value.split('.'), integer = BigInt(whole);
    return integer > 85n || integer === 85n && /[1-9]/.test(fraction);
}

export type DashboardFilters = { site_id: string; business_period_id: string; as_of: string; page: number };
export type DashboardOption = { id: string; label: string };
export type DashboardMetric = { available: boolean; amount: string | null; orders_count?: number | null; purchase_count?: number | null; receipt_count?: number | null; unavailable_reason?: string | null };
export type DashboardSite = { id: string; code: string; name: string; shift_available: boolean; shift: { id: string; status: string; stock_count_status: string | null; responsible_user: { id: string; name: string } | null } | null; net_sales_amount: string | null; checkout_collected_amount: string | null; sellable_qty: string | null };
export type DashboardData = {
    as_of: string; operational_as_of?: string; operational_basis?: string; filters: DashboardFilters;
    selected_site: DashboardOption | null; selected_period: (DashboardOption & { code: string; start_date: string; end_date: string; status: string }) | null;
    kpis: { net_sales: DashboardMetric; checkout_collected: DashboardMetric; new_debt: DashboardMetric; debt_collected: DashboardMetric; return_debt_offset: DashboardMetric };
    sites: { data: DashboardSite[]; pagination: { page: number; last_page: number; total: number; per_page: number }; totals: { open_count: number | null; pending_stock_count: number | null; closed_count: number | null } };
    alerts: {
        pending_costs: { available: boolean; count: number | null; overdue_count: number | null; overdue_lot_codes: string[]; overdue_more_count: number | null };
        pending_reviews: { available: boolean; stock_count: number | null; cash_count: number | null; count: number | null; preview: { kind: 'STOCK' | 'CASH'; site_name: string; product_name: string | null; variance_qty: string | null } | null };
        held_stock: { available: boolean; qty: string | null; lot_count: number | null; site_names: string[]; site_count: number | null };
        refund_outstanding: { available: boolean; amount: string | null; count: number | null; return_only: boolean; preview: { source_type: 'RETURN' | 'CORRECTION'; customer_name: string | null; customer_name_available: boolean; obligation_amount: string; paid_amount: string; remaining_amount: string } | null };
    };
    products: { available: boolean; totals: { sold_qty: string | null; stock_qty: string | null }; items: { id: string; code: string; name: string; image_url: string | null; sold_qty: string | null; stock_qty: string | null }[] };
    scope: { site_ids: string[]; stock_available: boolean; payments_available: boolean; stock_unavailable_reason?: string | null }; source_fingerprint: string;
};

/** Keep the authoritative decimal strings exact, including values above Number.MAX_SAFE_INTEGER. */
export function decimal(value: string | null | undefined, places?: number): string {
    if (value == null || !/^-?\d+(?:\.\d+)?$/.test(value)) return '—';
    const [whole = '', fraction = ''] = value.split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const digits = places == null ? fraction.replace(/0+$/, '') : fraction.padEnd(places, '0').slice(0, places);
    return grouped + (digits ? `,${digits}` : '');
}
export function money(value: string | null | undefined): string { const result = decimal(value); return result === '—' ? result : `${result}đ`; }
export function quantity(value: string | null | undefined): string { const result = decimal(value, 3); return result === '—' ? result : `${result} kg`; }
export function localDate(value: string): string { return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(value)); }
export function timestamp(value: string): string {
    const date = new Date(value);
    const day = new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Bangkok', day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
    const time = new Intl.DateTimeFormat('vi-VN', { timeZone: 'Asia/Bangkok', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(date);
    return `${day} · ${time}`;
}

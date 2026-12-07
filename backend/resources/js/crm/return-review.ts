import { decimal, money, quantity, timestamp } from './dashboard';
import type { Option } from './types';

export type ReturnReviewGroup = 'all' | 'legacy' | 'void';
export type ReturnReviewFilters = { group: ReturnReviewGroup; site_id: string | null; page: number; selected_id: string | null };
export type ReturnReviewSite = { id: string; code: string; name: string };
export type ReturnReviewPerson = { id: string; name: string };
export type ReturnReviewProduct = { id: string; code: string; name: string };
export type ReturnReviewLine = {
    id: string; line_no: number; sale_item_id: string | null; lot_id: string; lot_code: string;
    product: ReturnReviewProduct; qty: string; disposition: 'SELLABLE' | 'HOLD' | 'DESTROY' | 'VOID'; condition: 'SELLABLE' | 'HOLD';
    allocated_return_amount: string | null; effective_return_amount: string | null; linked_revenue_delta: string | null; notes: string | null;
};
export type ReturnReviewPayout = {
    id: string; code: string; amount: string; method: string; cashier: (ReturnReviewPerson & { username?: string | null }) | null;
    paid_at: string; posted_at: string; delivery_reference: string | null; remainder_reason: string | null;
    cash_context: { cash_session_id: string | null; cash_event_id: string | null; shift_id: string | null; business_period_id: string | null } | null;
};
export type ReturnReviewOriginalSale = {
    id: string; code: string; site_id: string; sale_kind: string; posted_at: string; total_qty: string; total_amount: string;
    customer_available: boolean; customer: { id: string; code: string; name: string } | null;
    items: { id: string; line_no: number; product: ReturnReviewProduct; lot_id: string; lot_code: string; qty: string; unit_price: string; line_amount: string }[];
};
export type ReturnReviewCase = {
    id: string; kind: 'RETURN' | 'VOID'; code: string; occurred_at: string; site: ReturnReviewSite;
    policy: 'DEBT_FIRST' | 'LEGACY_MANUAL_SPLIT' | null; classification_available: boolean; semantics: string; return_value?: string | null;
    sales_available: boolean; financial_available: boolean; customer_available: boolean; cash_available: boolean;
    customer_kind?: string | null; customer: { id: string; code: string; name: string } | null; sale: { id: string; code: string } | null;
    source: { id: string; code: string; reason: string | null; notes: string | null; posted_at: string; posted_by: ReturnReviewPerson | null } | null;
    quantities: { source_received_qty: string; sale_received_qty: string; sale_remaining_returnable_qty: string; basis: string; caption: string } | null;
    lines: ReturnReviewLine[];
    financial: {
        resolution_id: string; policy: string; basis_kind: string; status: string; effective_status: string | null; version: number;
        R: string | null; D: string | null; C: string | null; F: string | null; debt_after: string | null; paid: string | null; remaining: string | null;
        reason?: string | null; evidence_note?: string | null; legacy_evidence_note?: string | null;
        created_at?: string; approved_at?: string | null; created_by?: string; approved_by?: string | null;
        creator?: ReturnReviewPerson | null; approver?: ReturnReviewPerson | null;
    } | null;
    obligation: { id: string; approved_amount: string; paid_amount: string; remaining_amount: string; reserved_amount: string; available_amount: string; status: string; version: number } | null;
    payouts: ReturnReviewPayout[]; original_sale: ReturnReviewOriginalSale | null; customer_ledger_url: string | null;
};
export type ReturnReviewData = {
    basis: 'RETURN_CASE_HISTORY'; as_of: string; filters: ReturnReviewFilters;
    scope: { site_ids: string[]; selected_site: Option | null; label: string };
    tabs: Record<ReturnReviewGroup, number>;
    records: { rows: ReturnReviewCase[]; pagination: { page: number; last_page: number; total: number; per_page: number } };
    detail: ReturnReviewCase | null; void_queue: ReturnReviewCase | null; source_fingerprint: string; cash_review_url: string | null;
};

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const amount = (value: unknown): value is string | null => value === null || typeof value === 'string' && /^-?\d+(?:\.\d+)?$/.test(value);
const record = (value: unknown): value is Record<string, unknown> => !!value && typeof value === 'object' && !Array.isArray(value);
const text = (value: unknown): value is string => typeof value === 'string';
const natural = (value: unknown): value is number => Number.isSafeInteger(value) && (value as number) >= 0;
const identity = (value: unknown): boolean => record(value) && text(value.id) && uuid.test(value.id) && text(value.code) && text(value.name);
function validCase(value: unknown): value is ReturnReviewCase {
    if (!record(value) || !text(value.id) || !uuid.test(value.id) || !['RETURN', 'VOID'].includes(String(value.kind)) || !text(value.code) || !text(value.occurred_at) || !identity(value.site)) return false;
    if (!['DEBT_FIRST', 'LEGACY_MANUAL_SPLIT', null].includes(value.policy as string | null) || !['sales_available', 'financial_available', 'customer_available', 'cash_available'].every(key => typeof value[key] === 'boolean')) return false;
    if (value.customer !== null && !identity(value.customer) || value.sale !== null && !(record(value.sale) && text(value.sale.id) && text(value.sale.code))) return false;
    if (value.financial !== null && !(record(value.financial) && ['R', 'D', 'C', 'F', 'debt_after', 'paid', 'remaining'].every(key => amount((value.financial as Record<string, unknown>)[key])))) return false;
    if (record(value.financial) && (!['reason', 'evidence_note', 'legacy_evidence_note', 'created_at', 'approved_at', 'created_by', 'approved_by'].every(key => value.financial === null || !record(value.financial) || value.financial[key] === undefined || value.financial[key] === null || text(value.financial[key])) || !['creator', 'approver'].every(key => !record(value.financial) || value.financial[key] === undefined || value.financial[key] === null || record(value.financial[key]) && text((value.financial[key] as Record<string, unknown>).name)))) return false;
    if (!Array.isArray(value.lines) || !value.lines.every(line => record(line) && text(line.id) && identity(line.product) && text(line.qty) && amount(line.qty) && text(line.lot_code))) return false;
    if (!Array.isArray(value.payouts) || !value.payouts.every(row => record(row) && text(row.id) && text(row.code) && text(row.amount) && amount(row.amount) && text(row.method) && text(row.paid_at) && (row.cashier === null || record(row.cashier) && text(row.cashier.name)))) return false;
    if (value.quantities !== null && !(record(value.quantities) && ['source_received_qty', 'sale_received_qty', 'sale_remaining_returnable_qty'].every(key => text((value.quantities as Record<string, unknown>)[key]) && amount((value.quantities as Record<string, unknown>)[key])) && text(value.quantities.caption))) return false;
    if (value.original_sale !== null && !(record(value.original_sale) && text(value.original_sale.id) && text(value.original_sale.code) && value.original_sale.site_id === (value.site as Record<string, unknown>).id && record(value.sale) && value.original_sale.id === value.sale.id && value.sales_available === true && text(value.original_sale.posted_at) && amount(value.original_sale.total_qty) && amount(value.original_sale.total_amount) && Array.isArray(value.original_sale.items) && value.original_sale.items.every(line => record(line) && text(line.id) && identity(line.product) && text(line.lot_code) && ['qty', 'unit_price', 'line_amount'].every(key => text(line[key]) && amount(line[key]))))) return false;
    return true;
}
export function validReturnReviewData(value: unknown): value is ReturnReviewData {
    if (!record(value) || value.basis !== 'RETURN_CASE_HISTORY' || !text(value.as_of) || !text(value.source_fingerprint) || !/^[0-9a-f]{64}$/i.test(value.source_fingerprint)) return false;
    if (!record(value.filters) || !['all', 'legacy', 'void'].includes(String(value.filters.group)) || !natural(value.filters.page) || value.filters.page < 1) return false;
    if (!record(value.scope) || !Array.isArray(value.scope.site_ids) || !value.scope.site_ids.every(id => text(id) && uuid.test(id)) || !text(value.scope.label) || value.scope.selected_site !== null && !(record(value.scope.selected_site) && text(value.scope.selected_site.id) && text(value.scope.selected_site.label))) return false;
    if (!record(value.tabs) || !['all', 'legacy', 'void'].every(key => natural((value.tabs as Record<string, unknown>)[key]))) return false;
    if (!record(value.records) || !Array.isArray(value.records.rows) || !value.records.rows.every(validCase) || !record(value.records.pagination)) return false;
    const pagination = value.records.pagination;
    if (!['page', 'last_page', 'total', 'per_page'].every(key => natural(pagination[key])) || Number(pagination.page) < 1 || Number(pagination.last_page) < 1 || pagination.per_page !== 3) return false;
    return (value.detail === null || validCase(value.detail)) && (value.void_queue === null || validCase(value.void_queue));
}

export function returnMoney(value: string | null | undefined): string { return money(value); }
export function returnQuantity(value: string | null | undefined): string { return quantity(value); }
export function positiveReturnAmount(value: string | null | undefined): boolean { return typeof value === 'string' && /^\d+(?:\.\d+)?$/.test(value) && /[1-9]/.test(value); }
export function returnCustomerName(doc: ReturnReviewCase): string {
    if (!doc.customer_available) return '';
    if (doc.customer) return doc.customer.name;
    return ['RETAIL', 'WALK_IN'].includes(doc.customer_kind ?? '') ? 'Khách lẻ' : '';
}
export function returnPolicyLabel(doc: ReturnReviewCase): string {
    if (doc.policy === 'DEBT_FIRST') return 'Tự động cấn nợ';
    if (doc.policy === 'LEGACY_MANUAL_SPLIT') return 'Hồ sơ cũ · Chia thủ công';
    return doc.classification_available ? 'Lịch sử trả hàng' : 'Chưa có thông tin tài chính được phép xem';
}
export function returnStatus(doc: ReturnReviewCase): string {
    if (!doc.financial_available || !doc.financial) return 'Chưa có thông tin tài chính';
    const status = doc.financial.effective_status ?? doc.obligation?.status ?? doc.financial.status;
    if (status === 'PARTIALLY_PAID') return 'Chưa chi đủ';
    return ({ PENDING_REVIEW: 'Chờ đối soát', APPROVED_PENDING_PAYOUT: 'Chưa thực chi', SETTLED: 'Đã hoàn tất', REJECTED: 'Đã từ chối' } as Record<string, string>)[status] ?? 'Đang đối soát';
}
export function returnCardBadge(doc: ReturnReviewCase): string {
    if (doc.financial_available && positiveReturnAmount(doc.financial?.remaining)) return (doc.kind === 'VOID' ? 'Chờ đối soát hoàn ' : 'Còn hoàn ') + money(doc.financial!.remaining);
    if (doc.policy === 'LEGACY_MANUAL_SPLIT') return 'Hồ sơ cũ · Chia thủ công';
    return returnStatus(doc);
}
export function returnCaseTitle(doc: ReturnReviewCase): string {
    const name = returnCustomerName(doc);
    return doc.code + (doc.kind === 'VOID' ? ' · Hủy đơn' + (doc.original_sale?.sale_kind === 'WHOLESALE' ? ' sỉ' : '') : name ? ' · ' + name : '');
}
export function returnCaseCaption(doc: ReturnReviewCase): string {
    const sale = doc.sales_available && doc.sale ? ' · ' + (doc.kind === 'VOID' ? 'Đơn gốc ' : 'Đơn ') + doc.sale.code : '';
    const context = doc.kind === 'VOID' ? '' : ' · ' + (doc.policy === 'LEGACY_MANUAL_SPLIT' && returnStatus(doc) === 'Đã hoàn tất' ? 'Đã chốt lịch sử' : returnPolicyLabel(doc));
    return doc.site.name + sale + context;
}
/** This caption uses only the immutable financial stock prefix returned by Laravel. */
export function returnQuantityFacts(doc: ReturnReviewCase): string[] {
    if (!doc.sales_available) return [];
    const facts: string[] = [];
    if (doc.sale) facts.push('Đơn gốc: ' + doc.sale.code);
    for (const line of doc.lines) facts.push(quantity(line.qty) + ' ' + line.product.name + (doc.lines.length > 1 ? ' · Lô ' + line.lot_code + ' · ' + line.disposition : ''));
    if (doc.quantities) {
        const prefix = doc.original_sale
            ? `Lũy kế tại hồ sơ: ${decimal(doc.quantities.sale_received_qty)} / ${decimal(doc.original_sale.total_qty)} kg`
            : `Lũy kế tại hồ sơ: ${quantity(doc.quantities.sale_received_qty)} · Còn được trả ${quantity(doc.quantities.sale_remaining_returnable_qty)}`;
        facts.push(prefix + '. ' + doc.quantities.caption);
    }
    return facts;
}
export function returnCashHref(value: unknown): string { return value === '/crm/payment-receipts' ? value : ''; }
export function returnLedgerHref(doc: ReturnReviewCase): string {
    if (!doc.customer_available || !doc.customer || typeof doc.customer_ledger_url !== 'string' || !doc.customer_ledger_url.startsWith('/crm/customers?')) return '';
    const url = new URL(doc.customer_ledger_url, 'https://crm.invalid');
    if (url.origin !== 'https://crm.invalid' || url.pathname !== '/crm/customers' || url.hash || [...url.searchParams.keys()].length !== 2 || url.searchParams.get('site_id') !== doc.site.id || url.searchParams.get('customer_id') !== doc.customer.id) return '';
    return doc.customer_ledger_url;
}
export function returnPayoutReason(row: ReturnReviewPayout): string {
    const method = ({ CASH: 'Tiền mặt', BANK_TRANSFER: 'Chuyển khoản', TRANSFER: 'Chuyển khoản' } as Record<string, string>)[row.method] ?? 'Hình thức chi đã ghi nhận';
    return [method, row.remainder_reason, row.delivery_reference ? 'Tham chiếu: ' + row.delivery_reference : null].filter(Boolean).join(' · ');
}
export function returnFooter(doc: ReturnReviewCase): string {
    if (!doc.financial_available || !doc.financial) return 'Thông tin tài chính được hiển thị theo quyền tại sạp; không suy ra số tiền từ lịch sử kho.';
    if (positiveReturnAmount(doc.financial.remaining)) return `Chưa chi phần còn lại (${money(doc.financial.remaining)}) nên trạng thái giữ ở ${returnStatus(doc)}.`;
    return doc.financial.remaining === null ? 'Chưa có đủ dữ liệu được phép xem để xác định phần còn phải hoàn.' : 'Theo dõi theo kết quả cấn nợ và từng khoản thực chi đã ghi nhận.';
}
export function returnShortQuantity(value: string | null): string { return decimal(value); }

/** Optional facts stay absent when their native source or read permission is unavailable. */
export function returnAuditFacts(doc: ReturnReviewCase): { label: string; value: string }[] {
    if (!doc.financial_available || !doc.financial) return [];
    const finance = doc.financial, facts: { label: string; value: string }[] = [];
    for (const [label, value] of [['Lý do', finance.reason], ['Căn cứ đối soát', finance.evidence_note], ['Căn cứ hồ sơ cũ', finance.legacy_evidence_note]] as const) {
        if (typeof value === 'string' && value.trim()) facts.push({ label, value });
    }
    const when = (value: string | null | undefined) => typeof value === 'string' && !Number.isNaN(Date.parse(value)) ? timestamp(value) : '';
    const created = when(finance.created_at), approved = when(finance.approved_at);
    if (finance.creator || created) facts.push({ label: 'Lập hồ sơ', value: [finance.creator?.name, created].filter(Boolean).join(' · ') });
    if (finance.approver || approved) facts.push({ label: 'Duyệt hồ sơ', value: [finance.approver?.name, approved].filter(Boolean).join(' · ') });
    return facts;
}
